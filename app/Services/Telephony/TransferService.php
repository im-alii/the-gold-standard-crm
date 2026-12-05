<?php

namespace App\Services\Telephony;

use App\Models\Agent;
use App\Models\CallLeg;
use App\Models\CallLog;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\OwnerSetting;
use App\Models\QueueEntry;
use App\Models\Transfer;
use App\Models\TransferEvent;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The transfer engine (spec §3.2-§3.7). Owns every business decision:
 * who may take a call, atomic reservations, the per-agent FIFO queue,
 * warm hand-off, vendor exit, failures and overflow. The provider only
 * moves audio; Twilio webhooks feed results back through the on*()
 * methods, which are idempotent (Twilio retries webhooks).
 */
class TransferService
{
    /** Live calls currently running the overflow rule (re-entry guard). */
    protected array $overflowing = [];

    public function __construct(
        protected TelephonyProviderInterface $provider,
        protected OneTimeSecretService $secrets,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Live calls: vendor <-> prospect
    |--------------------------------------------------------------------------
    */

    /**
     * Start the prospect call for a lead. $mode: browser (CRM softphone),
     * phone (Twilio calls the vendor's mobile first, M0.4) or dialer
     * (the vendor's own dialer sends the prospect to the shared DID and
     * keys in the transfer code).
     */
    public function startCall(User $vendorUser, Lead $lead, string $mode): LiveCall
    {
        if (! in_array($mode, ['browser', 'phone', 'dialer'], true)) {
            throw new RuntimeException('Unknown calling mode: '.$mode);
        }

        if ($mode === 'dialer' && ! $this->provider->supportsDialerBridge()) {
            throw new RuntimeException('Dialer hand-in needs live Twilio mode (Settings > Telephony).');
        }

        $busy = LiveCall::active()->where('vendor_user_id', $vendorUser->id)->exists();

        if ($busy) {
            throw new RuntimeException('You already have a live call. End it before starting another.');
        }

        $call = LiveCall::create([
            'lead_id' => $lead->id,
            'vendor_id' => $lead->vendor_id,
            'vendor_user_id' => $vendorUser->id,
            'conference_name' => 'gs-call-'.Str::lower((string) Str::ulid()),
            'vendor_mode' => $mode,
            'transfer_code' => $mode === 'dialer' ? $this->newTransferCode() : null,
            'status' => $mode === 'dialer' ? 'awaiting_dialer' : 'dialing_vendor',
            'started_at' => now(),
        ]);

        $this->event($call, null, 'call_started', match ($mode) {
            'phone' => 'Calling the vendor\'s phone first',
            'dialer' => 'Waiting for the vendor dialer to send the prospect (code '.$call->transfer_code.')',
            default => 'Vendor softphone',
        });

        if ($mode === 'dialer') {
            return $call;
        }

        try {
            $this->provider->connectVendor($call, $vendorUser);
        } catch (RuntimeException $exception) {
            $call->update(['status' => 'failed', 'failure_reason' => $exception->getMessage(), 'ended_at' => now()]);
            $this->event($call, null, 'call_failed', $exception->getMessage());

            throw $exception;
        }

        if (! $this->provider->isLive()) {
            // Demo: every leg answers instantly.
            $this->onVendorLeg($call->fresh(), 'answered', $call->vendor_call_sid);
            $this->onProspectLeg($call->fresh(), 'answered', $call->fresh()->prospect_call_sid);
        }

        return $call->fresh();
    }

    /** Twilio status for the vendor leg (also the M0.8 recall leg). */
    public function onVendorLeg(LiveCall $call, string $status, ?string $callSid = null): void
    {
        if ($call->isEnded()) {
            return;
        }

        $this->leg($call, null, 'vendor', $callSid, $status);

        if (in_array($status, ['answered', 'in-progress'], true)) {
            if ($call->vendor_connected) {
                return;
            }

            $call->update(['vendor_connected' => true, 'vendor_call_sid' => $callSid ?: $call->vendor_call_sid]);

            if ($call->status === 'dialing_vendor') {
                $call->update(['status' => 'dialing_prospect']);
                $this->event($call, null, 'vendor_connected', 'Vendor answered; dialling the prospect');

                try {
                    $this->provider->dialProspect($call);
                } catch (RuntimeException $exception) {
                    $this->finishCall($call, 'failed', $exception->getMessage());
                }

                return;
            }

            $this->event($call, $call->openTransfer(), 'vendor_rejoined', 'Vendor called back in for the warm introduction');

            return;
        }

        if (! in_array($status, ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true)) {
            return;
        }

        if (in_array($call->status, ['dialing_vendor', 'dialing_prospect'], true)) {
            try {
                $this->provider->endLiveCall($call);
            } catch (RuntimeException) {
                // Nothing left to hang up.
            }

            $this->finishCall($call, 'failed', $call->vendor_connected
                ? 'Vendor hung up before the prospect answered.'
                : 'Vendor leg did not connect ('.$status.').');

            return;
        }

        $call->update(['vendor_connected' => false]);
        $this->vendorDropped($call);
    }

    /** Twilio status for the prospect leg. */
    public function onProspectLeg(LiveCall $call, string $status, ?string $callSid = null): void
    {
        if ($call->isEnded()) {
            return;
        }

        $this->leg($call, null, 'prospect', $callSid, $status);

        if (in_array($status, ['answered', 'in-progress'], true)) {
            if ($call->prospect_connected) {
                return;
            }

            $call->update([
                'prospect_connected' => true,
                'prospect_call_sid' => $callSid ?: $call->prospect_call_sid,
                'status' => 'live',
                'connected_at' => now(),
            ]);

            $this->event($call, null, 'prospect_connected', 'Prospect is on the line');

            return;
        }

        if (! in_array($status, ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true)) {
            return;
        }

        if (! $call->prospect_connected) {
            $this->finishCall($call, 'failed', match ($status) {
                'busy' => 'Prospect line was busy.',
                'no-answer' => 'Prospect did not answer.',
                default => 'Prospect call could not be connected ('.$status.').',
            });

            return;
        }

        $this->finishCall($call, 'ended', 'Prospect hung up.');
    }

    /** Conference events: keep the CF sid; conference-end is a safety net. */
    public function onConferenceEvent(LiveCall $call, string $event, ?string $conferenceSid): void
    {
        if (! empty($conferenceSid) && $call->conference_sid !== $conferenceSid) {
            $call->update(['conference_sid' => $conferenceSid]);
        }

        if ($event === 'conference-end' && ! $call->isEnded()) {
            $this->finishCall($call, 'ended', 'Conference ended.');
        }
    }

    /** A vendor's own dialer handed the prospect in on the shared DID. */
    public function attachDialerProspect(LiveCall $call, string $callSid): void
    {
        $call->update([
            'prospect_call_sid' => $callSid,
            'prospect_connected' => true,
            'status' => 'live',
            'connected_at' => now(),
        ]);

        $this->leg($call, null, 'prospect', $callSid, 'answered');
        $this->event($call, null, 'prospect_connected', 'Prospect handed in by the vendor dialer');
    }

    /** Vendor ends the whole call from the desk. */
    public function endCall(LiveCall $call, string $reason = 'Ended by the vendor.'): void
    {
        if ($call->isEnded()) {
            return;
        }

        try {
            $this->provider->endLiveCall($call);
        } catch (RuntimeException) {
            // The legs may already be gone; local state still closes.
        }

        $this->finishCall($call, 'ended', $reason);
    }

    /** Announced hold for the prospect (spec §3.7: never a silent hold). */
    public function setHold(LiveCall $call, bool $hold): void
    {
        if (! $call->isLive()) {
            throw new RuntimeException('The prospect is not on the line.');
        }

        if ($call->prospect_on_hold === $hold) {
            return;
        }

        $this->provider->setProspectHold($call, $hold);
        $call->update(['prospect_on_hold' => $hold]);
        $this->event($call, $call->openTransfer(), $hold ? 'prospect_on_hold' : 'prospect_off_hold', $hold ? 'Caller hears the hold announcement' : 'Caller back with the vendor');
    }

    /**
     * Vendor leaves (spec §3.3 step 5 / §3.7):
     *  - agent connected: only after acknowledging the approved intro;
     *    the client and agent stay connected.
     *  - transfer queued or ringing: the prospect is put on announced
     *    hold first; $recall rings the vendor back in for the intro when
     *    the agent picks up (M0.8).
     *  - nothing in play: refused, the client would be left alone.
     */
    public function vendorLeave(LiveCall $call, bool $acknowledged, bool $recall = false): void
    {
        $transfer = $call->openTransfer();

        if (! $call->vendor_connected) {
            return;
        }

        if ($transfer === null) {
            throw new RuntimeException('Transfer the call to an agent (or end it) before you leave — the client would be left alone.');
        }

        if ($transfer->isConnected()) {
            if (! $acknowledged && $transfer->script_acknowledged_at === null) {
                throw new RuntimeException('Confirm you completed the approved introduction before leaving.');
            }

            $transfer->update(['script_acknowledged_at' => $transfer->script_acknowledged_at ?? now()]);
        } else {
            $this->setHold($call, true);
            $call->update(['recall_vendor' => $recall && $call->vendor_mode !== 'dialer']);
        }

        $this->provider->removeVendor($call);
        $call->update(['vendor_connected' => false]);
        $this->vendorDropped($call);
    }

    /** Acknowledge the approved introduction (spec §3.6) without leaving. */
    public function acknowledgeScript(Transfer $transfer): void
    {
        if ($transfer->script_acknowledged_at === null) {
            $transfer->update(['script_acknowledged_at' => now()]);
            $this->event($transfer->liveCall, $transfer, 'script_acknowledged', 'Vendor confirmed the approved introduction');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Transfers
    |--------------------------------------------------------------------------
    */

    /**
     * Reserve an agent for a live call: 'direct' (Transfer Now, agent is
     * free) or 'queued' (Add to Queue behind a busy agent). Everything is
     * re-checked on the server under a row lock, so two vendors clicking
     * the same agent in the same second cannot both win (spec §3.5).
     * A repeated $requestId returns the first transfer (idempotent).
     */
    public function createTransfer(LiveCall $call, Agent $agent, string $type, ?string $requestId = null): Transfer
    {
        if (! in_array($type, ['direct', 'queued'], true)) {
            throw new RuntimeException('Unknown transfer type: '.$type);
        }

        if ($requestId !== null) {
            $existing = Transfer::where('request_id', $requestId)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $transfer = DB::transaction(function () use ($call, $agent, $type, $requestId) {
            $lockedAgent = Agent::whereKey($agent->id)->lockForUpdate()->with('user')->firstOrFail();
            $lockedCall = LiveCall::whereKey($call->id)->lockForUpdate()->with('lead')->firstOrFail();

            $this->assertTransferable($lockedCall, $lockedAgent, $type);

            $transfer = Transfer::create([
                'live_call_id' => $lockedCall->id,
                'lead_id' => $lockedCall->lead_id,
                'vendor_id' => $lockedCall->vendor_id,
                'agent_id' => $lockedAgent->id,
                'shared_did' => TwilioConfig::sharedDid(),
                'status' => $type === 'queued' ? 'queued' : 'reserved',
                'transfer_type' => $type,
                'request_id' => $requestId,
                'reserved_at' => now(),
            ]);

            // Mandatory one-time secret for direct AND queued transfers; a
            // failure here rolls the reservation back.
            $secret = $this->secrets->createForTransfer($transfer);

            CallLog::create([
                'transfer_id' => $transfer->id,
                'vendor_id' => $transfer->vendor_id,
                'agent_id' => $transfer->agent_id,
                'team_id' => $lockedAgent->team_id,
                'direction' => 'inbound',
                'status' => $transfer->status,
                'transfer_type' => $type,
                'onetime_secret_receipt' => $secret['receipt_identifier'] ?? null,
                'started_at' => now(),
            ]);

            if ($type === 'queued') {
                $position = (int) QueueEntry::where('agent_id', $lockedAgent->id)->max('position') + 1;

                QueueEntry::create([
                    'transfer_id' => $transfer->id,
                    'agent_id' => $lockedAgent->id,
                    'position' => $position,
                    'status' => 'waiting',
                    'enqueued_at' => now(),
                    'expires_at' => now()->addMinutes(TelephonySettings::maxWaitMinutes()),
                ]);

                $lockedCall->lead?->update(['status' => 'queued']);
            }

            $this->event($lockedCall, $transfer, $type === 'queued' ? 'queued' : 'reserved', ($type === 'queued' ? 'Queued behind ' : 'Reserved ').$lockedAgent->user?->name);

            return $transfer;
        });

        if ($type === 'direct') {
            $this->ring($transfer);
        }

        return $transfer->fresh();
    }

    /**
     * Server-side eligibility (spec §3.2): licensed for the client's state,
     * active seat, real-time presence, queue rules. Never trusts the screen.
     */
    protected function assertTransferable(LiveCall $call, Agent $agent, string $type): void
    {
        if (! $call->isLive()) {
            throw new RuntimeException('The prospect is not on the line any more, so nothing can be transferred.');
        }

        if ($call->transfers()->whereIn('status', Transfer::OPEN_STATUSES)->exists()) {
            throw new RuntimeException('This call already has a transfer in progress. Cancel it first to choose another agent.');
        }

        $state = (string) $call->lead?->state;

        if (! Agent::whereKey($agent->id)->licensedFor($state)->exists()) {
            throw new RuntimeException('Agent '.$agent->user?->name.' is not licensed for '.$state.'.');
        }

        $presence = AgentPresence::forAgent($agent);

        if ($type === 'direct' && ! $presence['can_transfer_now']) {
            throw new RuntimeException($presence['can_queue']
                ? 'Agent '.$agent->user?->name.' is on a call — use Add to Queue.'
                : 'Agent '.$agent->user?->name.' is '.$presence['label'].' and cannot take a transfer.');
        }

        if ($type === 'queued' && ! $presence['can_queue']) {
            throw new RuntimeException(match (true) {
                $presence['can_transfer_now'] => 'Agent '.$agent->user?->name.' is free — use Transfer Now.',
                $presence['queue_full'] => 'Agent '.$agent->user?->name.'\'s queue is full ('.$presence['capacity'].' waiting). Choose another agent.',
                default => 'Agent '.$agent->user?->name.' is '.$presence['label'].' and is not taking queued calls.',
            });
        }
    }

    /** Ring the transfer's agent into the live call. */
    protected function ring(Transfer $transfer): void
    {
        $transfer->loadMissing(['liveCall', 'agent.user']);
        $call = $transfer->liveCall;

        try {
            if ($call->prospect_on_hold) {
                $this->provider->setProspectHold($call, false);
                $call->update(['prospect_on_hold' => false]);
            }

            $this->provider->connectAgent($transfer);
        } catch (RuntimeException $exception) {
            $this->failTransfer($transfer->fresh(), 'failed', 'Could not ring the agent: '.$exception->getMessage());

            throw $exception;
        }

        Transfer::whereKey($transfer->id)->where('status', 'reserved')->update(['status' => 'ringing', 'ringing_at' => now()]);
        $transfer->refresh();
        $transfer->queueEntry()->where('status', 'waiting')->update(['status' => 'ringing']);
        CallLog::where('transfer_id', $transfer->id)->update(['status' => 'ringing', 'provider_call_id' => $transfer->agent_call_sid]);
        $this->event($call, $transfer, 'agent_ringing', $transfer->agent?->user?->name.' is ringing');

        // M0.8: bring the vendor back for the warm introduction.
        if ($call->recall_vendor && ! $call->vendor_connected && $call->vendorUser !== null) {
            try {
                $this->provider->connectVendor($call, $call->vendorUser);
                $call->update(['recall_vendor' => false]);
                $this->event($call, $transfer, 'vendor_recalled', 'Calling the vendor back for the introduction');
            } catch (RuntimeException $exception) {
                $this->event($call, $transfer, 'vendor_recall_failed', $exception->getMessage());
            }
        }
    }

    /** Twilio status for an agent leg. */
    public function onAgentLeg(Transfer $transfer, string $status, ?string $callSid = null, ?int $duration = null): void
    {
        $transfer->loadMissing(['liveCall', 'agent.user']);

        $this->leg($transfer->liveCall, $transfer, 'agent', $callSid, $status);

        if (! $transfer->isOpen()) {
            return;
        }

        if (in_array($status, ['answered', 'in-progress'], true)) {
            if ($transfer->isConnected()) {
                return;
            }

            $vendorOnLine = (bool) $transfer->liveCall?->vendor_connected;

            $transfer->update([
                'status' => $vendorOnLine ? 'joined' : 'vendor_left',
                'answered_at' => now(),
                'joined_at' => now(),
                'vendor_left_at' => $vendorOnLine ? null : now(),
                'agent_call_sid' => $callSid ?: $transfer->agent_call_sid,
            ]);

            $transfer->queueEntry()->update(['status' => 'connected']);
            CallLog::where('transfer_id', $transfer->id)->update(['status' => 'joined']);
            $transfer->lead?->update(['status' => 'transferred']);
            $this->event($transfer->liveCall, $transfer, 'agent_joined', $vendorOnLine
                ? $transfer->agent?->user?->name.' joined — vendor can introduce the client'
                : $transfer->agent?->user?->name.' joined — vendor not on the line, compliant fallback hand-off');

            return;
        }

        if ($status === 'completed' && $transfer->isConnected()) {
            $this->completeTransfer($transfer, $duration);

            return;
        }

        if (in_array($status, ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true)) {
            $reason = match ($status) {
                'busy' => 'Agent declined the call.',
                'no-answer' => 'Agent did not answer within '.TelephonySettings::ringTimeoutSeconds().' seconds.',
                'failed' => 'Agent phone/softphone could not be reached.',
                default => 'Agent leg ended before answering.',
            };

            // Take the agent off the line first, so the failed transfer does
            // not immediately ring the same absent agent with the next caller.
            $this->missedCall($transfer->agent, $transfer);
            $this->failTransfer($transfer->fresh(), 'failed', $reason);
        }
    }

    /** The agent hangs up from the workstation. */
    public function agentHangUp(Transfer $transfer): void
    {
        try {
            $this->provider->hangUpAgent($transfer);
        } catch (RuntimeException) {
            // Already gone on Twilio's side.
        }

        if (! $this->provider->isLive()) {
            $this->onAgentLeg($transfer, $transfer->isConnected() ? 'completed' : 'busy');
        }
    }

    /** Vendor cancels a ringing/queued transfer (to redirect to another agent). */
    public function cancelTransfer(Transfer $transfer, string $reason): void
    {
        if (! $transfer->isOpen()) {
            return;
        }

        if ($transfer->isConnected()) {
            throw new RuntimeException('The agent is already talking to the client; the transfer cannot be cancelled.');
        }

        if ($transfer->status === 'ringing') {
            try {
                $this->provider->hangUpAgent($transfer);
            } catch (RuntimeException) {
                // Ringing already stopped.
            }
        }

        $this->failTransfer($transfer, 'cancelled', $reason);
    }

    /**
     * Close a transfer that did not complete. Frees the agent and keeps
     * the client: the vendor (if still on the line) chooses another agent,
     * otherwise the owner's overflow rule applies (spec §3.5 / §3.7).
     */
    public function failTransfer(Transfer $transfer, string $status, string $reason): void
    {
        $transfer->loadMissing(['liveCall', 'agent']);

        if (! $transfer->isOpen()) {
            return;
        }

        $transfer->update(['status' => $status, 'failure_reason' => $reason, 'ended_at' => now()]);
        $transfer->queueEntry()->whereIn('status', ['waiting', 'ringing'])->update([
            'status' => $status === 'expired' ? 'expired' : 'cancelled',
            'cancel_reason' => $reason,
        ]);
        CallLog::where('transfer_id', $transfer->id)->update(['status' => $status, 'ended_at' => now()]);
        $this->event($transfer->liveCall, $transfer, 'transfer_'.$status, $reason);

        $call = $transfer->liveCall?->fresh();

        if ($call !== null && $call->isLive() && ! $call->vendor_connected) {
            $this->overflow($call, $transfer);
        }

        if ($transfer->agent !== null) {
            $this->promoteNextQueued($transfer->agent);
        }
    }

    protected function completeTransfer(Transfer $transfer, ?int $duration): void
    {
        $transfer->update(['status' => 'completed', 'ended_at' => now()]);
        $transfer->queueEntry()->update(['status' => 'connected']);
        CallLog::where('transfer_id', $transfer->id)->update(array_filter([
            'status' => 'completed',
            'ended_at' => now(),
            'duration_seconds' => $duration ?? ($transfer->joined_at ? (int) $transfer->joined_at->diffInSeconds(now()) : null),
        ], fn ($value) => $value !== null));
        $this->event($transfer->liveCall, $transfer, 'call_completed', 'Agent call ended');

        // The agent leg ends the conference, so the prospect leg is gone too.
        $call = $transfer->liveCall?->fresh();

        if ($call !== null && ! $call->isEnded()) {
            if (! $this->provider->isLive()) {
                $this->finishCall($call, 'ended', 'Agent ended the call.');
            }
        }

        if ($transfer->agent !== null) {
            $this->promoteNextQueued($transfer->agent);
        }
    }

    /**
     * When the agent's line is free, ring the oldest valid queued caller
     * before any new transfer (spec §3.7). Safe to call any time.
     */
    public function promoteNextQueued(Agent $agent): ?Transfer
    {
        $lock = Cache::lock('promote-agent-'.$agent->id, 10);

        if (! $lock->get()) {
            return null;
        }

        try {
            for ($attempt = 0; $attempt < 10; $attempt++) {
                $agent = $agent->fresh(['user']);

                if (AgentPresence::forAgent($agent)['state'] !== 'available') {
                    return null;
                }

                $entry = QueueEntry::where('agent_id', $agent->id)
                    ->where('status', 'waiting')
                    ->orderBy('position')
                    ->orderBy('id')
                    ->with('transfer.liveCall')
                    ->first();

                if ($entry === null) {
                    return null;
                }

                $transfer = $entry->transfer;

                if ($transfer === null || ! $transfer->isOpen() || ! $transfer->liveCall?->isLive()) {
                    if ($transfer !== null) {
                        $this->failTransfer($transfer, 'abandoned', 'Caller left the queue before the agent was free.');
                    } else {
                        $entry->update(['status' => 'cancelled', 'cancel_reason' => 'Transfer missing.']);
                    }

                    continue;
                }

                $transfer->update(['status' => 'reserved']);
                $this->event($transfer->liveCall, $transfer, 'queue_promoted', 'Agent free — ringing the next queued caller');

                try {
                    $this->ring($transfer);

                    return $transfer->fresh();
                } catch (RuntimeException) {
                    continue;
                }
            }

            return null;
        } finally {
            $lock->release();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Agents
    |--------------------------------------------------------------------------
    */

    /** Agent (or Owner) sets Available / Break / Offline. */
    public function setAgentStatus(Agent $agent, string $status, string $by = 'agent'): void
    {
        if (! in_array($status, Agent::MANUAL_STATUSES, true)) {
            throw new RuntimeException('Unknown status: '.$status);
        }

        $agent->update(['status' => $status]);

        if ($status === 'Available') {
            $this->promoteNextQueued($agent);

            return;
        }

        $this->releaseQueue($agent, 'Agent '.$agent->user?->name.' went '.$status.($by === 'owner' ? ' (set by the Owner)' : '').'.');
    }

    /** Softphone heartbeat from the workstation. */
    public function heartbeat(Agent $agent, bool $deviceRegistered): void
    {
        $wasOnline = AgentPresence::isOnline($agent);

        $agent->update(['last_seen_at' => now(), 'device_registered' => $deviceRegistered]);

        if (! $wasOnline && AgentPresence::isOnline($agent)) {
            $this->promoteNextQueued($agent);
        }
    }

    /** Waiting callers of an agent who became unavailable get the overflow path. */
    protected function releaseQueue(Agent $agent, string $reason): void
    {
        $entries = QueueEntry::where('agent_id', $agent->id)
            ->where('status', 'waiting')
            ->with('transfer')
            ->orderBy('position')
            ->get();

        foreach ($entries as $entry) {
            if ($entry->transfer !== null) {
                $this->failTransfer($entry->transfer, 'cancelled', $reason);
            }
        }
    }

    /** Owner setting: a missed/declined call takes the agent off the line. */
    protected function missedCall(?Agent $agent, Transfer $missed): void
    {
        if ($agent === null || OwnerSetting::get('missed_call_sets_break', '1') !== '1') {
            return;
        }

        if ($agent->fresh()->status === 'Available') {
            $agent->update(['status' => 'Break']);
            $this->event($missed->liveCall, $missed, 'agent_set_break', 'Agent '.$agent->user?->name.' missed a call and was set to Break');
            $this->releaseQueue($agent, 'Agent '.$agent->user?->name.' missed a call and was set to Break.');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Overflow, sweeping, closing
    |--------------------------------------------------------------------------
    */

    /**
     * The vendor is gone and the agent did not take the caller. Owner rule
     * (spec §3.5/§3.7): ring the next available eligible agent, or play
     * the callback message and record a callback request. Never counts as
     * a completed warm transfer.
     */
    protected function overflow(LiveCall $call, Transfer $failed): void
    {
        if (isset($this->overflowing[$call->id])) {
            return;
        }

        $this->overflowing[$call->id] = true;

        try {
            $this->runOverflow($call, $failed);
        } finally {
            unset($this->overflowing[$call->id]);
        }
    }

    protected function runOverflow(LiveCall $call, Transfer $failed): void
    {
        if (TelephonySettings::overflowAction() === 'next_available') {
            $candidates = $this->eligibleAgents($call->lead?->state ?? '')
                ->where('id', '!=', $failed->agent_id)
                ->filter(fn (Agent $agent) => $agent->presence['can_transfer_now']);

            foreach ($candidates as $candidate) {
                try {
                    $this->createTransfer($call, $candidate, 'direct');
                    $this->event($call, null, 'overflow_redirect', 'Redirected to '.$candidate->user?->name);

                    return;
                } catch (RuntimeException) {
                    continue;
                }
            }
        }

        $call = $call->fresh();

        if ($call->isEnded() || $call->openTransfer() !== null) {
            return;
        }

        $call->lead?->update(['status' => 'callback_requested']);
        $this->event($call, null, 'callback_requested', 'No agent available — caller told an agent will call back');

        try {
            $this->provider->endLiveCall($call, TelephonySettings::callbackMessage());
        } catch (RuntimeException) {
            // The caller may already be gone.
        }

        $this->finishCall($call, 'ended', 'Callback requested — no agent available.');
    }

    /**
     * The vendor's leg is gone. Protect the client: a connected agent keeps
     * talking; a ringing/queued transfer keeps the caller on announced hold;
     * with nothing in play the call ends with the callback message.
     */
    protected function vendorDropped(LiveCall $call): void
    {
        $call = $call->fresh();
        $transfer = $call->openTransfer();

        if ($transfer !== null && $transfer->isConnected()) {
            if ($transfer->status === 'joined') {
                $transfer->update(['status' => 'vendor_left', 'vendor_left_at' => now()]);
                $this->event($call, $transfer, 'vendor_left', 'Vendor left; client and agent still connected');
            }

            return;
        }

        if (! $call->isLive()) {
            return;
        }

        if ($transfer !== null) {
            if (! $call->prospect_on_hold) {
                try {
                    $this->provider->setProspectHold($call, true);
                    $call->update(['prospect_on_hold' => true]);
                } catch (RuntimeException) {
                    // Hold is best effort; the transfer still continues.
                }
            }

            $this->event($call, $transfer, 'vendor_left', 'Vendor left; caller on announced hold until the agent answers');

            return;
        }

        $this->event($call, null, 'vendor_dropped', 'Vendor left with no agent selected');
        $this->overflow($call, new Transfer);
    }

    /**
     * Close the live call and every transfer still in play. Idempotent.
     */
    public function finishCall(LiveCall $call, string $status, string $reason): void
    {
        $call = $call->fresh();

        if ($call->isEnded()) {
            return;
        }

        $call->update([
            'status' => $status,
            'failure_reason' => $status === 'failed' ? $reason : $call->failure_reason,
            'vendor_connected' => false,
            'prospect_connected' => false,
            'prospect_on_hold' => false,
            'ended_at' => now(),
        ]);

        $this->event($call, null, $status === 'failed' ? 'call_failed' : 'call_ended', $reason);

        foreach ($call->transfers()->whereIn('status', Transfer::OPEN_STATUSES)->get() as $transfer) {
            if ($transfer->isConnected()) {
                $this->completeTransfer($transfer, null);

                continue;
            }

            if ($transfer->status === 'ringing') {
                try {
                    $this->provider->hangUpAgent($transfer);
                } catch (RuntimeException) {
                    // Already stopped.
                }
            }

            $this->failTransfer($transfer, 'abandoned', 'Caller hung up before an agent joined.');
        }

        CallLeg::where('live_call_id', $call->id)->whereNull('ended_at')->update(['ended_at' => now()]);
    }

    /**
     * Safety net run every minute and on live screens (throttled):
     * expire queued callers past the max wait, fail stuck reservations
     * and ringing legs whose webhook never came, promote free agents.
     */
    public function sweep(): array
    {
        $expired = 0;

        $stale = QueueEntry::where('status', 'waiting')->where('expires_at', '<', now())->with('transfer')->get();

        foreach ($stale as $entry) {
            if ($entry->transfer !== null) {
                $this->failTransfer($entry->transfer, 'expired', 'Waited longer than '.TelephonySettings::maxWaitMinutes().' minutes in the queue.');
                $expired++;
            }
        }

        $stuckRinging = Transfer::where('status', 'ringing')
            ->where('ringing_at', '<', now()->subSeconds(TelephonySettings::ringTimeoutSeconds() + 45))
            ->get();

        foreach ($stuckRinging as $transfer) {
            $this->failTransfer($transfer, 'failed', 'No answer from the agent leg (no provider callback).');
        }

        $stuckReserved = Transfer::where('status', 'reserved')
            ->where('updated_at', '<', now()->subSeconds(60))
            ->get();

        foreach ($stuckReserved as $transfer) {
            $this->failTransfer($transfer, 'failed', 'The agent was never rung (provider did not respond).');
        }

        $stuckCalls = LiveCall::whereIn('status', ['dialing_vendor', 'dialing_prospect'])
            ->where('created_at', '<', now()->subMinutes(3))
            ->get();

        foreach ($stuckCalls as $call) {
            $this->finishCall($call, 'failed', 'Call never connected.');
        }

        LiveCall::where('status', 'awaiting_dialer')
            ->where('created_at', '<', now()->subMinutes(30))
            ->get()
            ->each(fn (LiveCall $call) => $this->finishCall($call, 'ended', 'Dialer never handed the prospect in.'));

        $promoted = 0;

        $agents = Agent::whereHas('queueEntries', fn ($query) => $query->where('status', 'waiting'))->get();

        foreach ($agents as $agent) {
            if ($this->promoteNextQueued($agent) !== null) {
                $promoted++;
            }
        }

        return ['expired' => $expired, 'promoted' => $promoted, 'agents' => $agents->count()];
    }

    /** sweep(), at most once every 10 seconds (called by live screens). */
    public function sweepThrottled(): void
    {
        if (Cache::add('telephony-sweep', true, 10)) {
            $this->sweep();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Queries
    |--------------------------------------------------------------------------
    */

    /**
     * Agents licensed for a state with an active seat, each with ->presence.
     *
     * @return Collection<int, Agent>
     */
    public function eligibleAgents(string $state)
    {
        if ($state === '') {
            return collect();
        }

        $agents = Agent::licensedFor($state)
            ->whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->with(['user:id,name,status,phone', 'team:id,name'])
            ->orderBy('id')
            ->get();

        $presence = AgentPresence::forAgents($agents);

        return $agents->each(function (Agent $agent) use ($presence): void {
            $agent->presence = $presence[$agent->id];
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function event(?LiveCall $call, ?Transfer $transfer, string $event, ?string $detail = null): void
    {
        TransferEvent::create([
            'live_call_id' => $call?->id,
            'transfer_id' => $transfer?->id,
            'event' => $event,
            'detail' => $detail === null ? null : Str::limit($detail, 250),
        ]);
    }

    /** One call_legs row per provider leg, updated as Twilio reports. */
    protected function leg(?LiveCall $call, ?Transfer $transfer, string $leg, ?string $callSid, string $status): void
    {
        if ($call === null) {
            return;
        }

        $row = CallLeg::firstOrCreate(
            ['live_call_id' => $call->id, 'transfer_id' => $transfer?->id, 'leg' => $leg, 'call_sid' => $callSid ?: null],
            ['started_at' => now()]
        );

        $terminal = in_array($status, ['completed', 'busy', 'no-answer', 'failed', 'canceled'], true);

        $row->update(array_filter([
            'result' => $status,
            'ended_at' => $terminal ? now() : null,
        ], fn ($value) => $value !== null));
    }

    protected function newTransferCode(): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (LiveCall::active()->where('transfer_code', $code)->exists());

        return $code;
    }
}
