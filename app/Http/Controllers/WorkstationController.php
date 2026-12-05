<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\CallLog;
use App\Models\QueueEntry;
use App\Models\Transfer;
use App\Services\Telephony\AgentPresence;
use App\Services\Telephony\OneTimeSecretService;
use App\Services\Telephony\PhoneNumber;
use App\Services\Telephony\TelephonyPresenter;
use App\Services\Telephony\TelephonySettings;
use App\Services\Telephony\TransferService;
use App\Services\Telephony\TwilioConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * LOA Closer Workstation (spec §3.4 receiving side, §3.7 agent side):
 * presence, softphone, incoming screen-pop delivered through the
 * one-time secret, "Next Call Queued" panel and today's calls.
 */
class WorkstationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:transfers.view.own'),
        ];
    }

    public function index(): View
    {
        return view('transfers.workstation', [
            'agent' => Auth::user()->agent,
            'twilioLive' => TwilioConfig::isLive(),
            'softphoneReady' => TwilioConfig::isLive() && TwilioConfig::hasApiKey(),
            'ringTimeout' => TelephonySettings::ringTimeoutSeconds(),
        ]);
    }

    /** Live workstation data, polled every 2 seconds. */
    public function state(TransferService $service, OneTimeSecretService $secrets): JsonResponse
    {
        $service->sweepThrottled();

        $user = Auth::user();
        $agent = $this->agent();

        $current = Transfer::where('agent_id', $agent->id)
            ->whereIn('status', Transfer::HOLDS_AGENT_STATUSES)
            ->with(['liveCall', 'lead'])
            ->latest('id')
            ->first();

        $queue = QueueEntry::where('agent_id', $agent->id)
            ->where('status', 'waiting')
            ->orderBy('position')
            ->orderBy('id')
            ->with(['transfer.lead', 'transfer.vendor'])
            ->get();

        $today = CallLog::where('agent_id', $agent->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->with(['transfer.lead:id,client_name,state', 'vendor:id,name'])
            ->latest('id')
            ->take(15)
            ->get()
            ->map(fn (CallLog $log) => [
                'time' => $log->created_at?->format('H:i'),
                'client' => $log->transfer?->lead?->client_name,
                'state' => $log->transfer?->lead?->state,
                'vendor' => $log->vendor?->name,
                'type' => $log->transfer_type === 'queued' ? 'Queued' : 'Direct',
                'status' => $log->transfer?->statusLabel() ?? $log->status,
                'badge' => $log->transfer?->statusBadgeClass() ?? 'badge-status-muted',
                'duration' => $log->duration_seconds,
            ]);

        return response()->json([
            'presence' => AgentPresence::forAgent($agent->fresh(['user'])),
            'current' => $current !== null ? $this->screenPop($current, $secrets) : null,
            'queue' => $queue->values()->map(fn (QueueEntry $entry, int $index) => [
                'position' => $index + 1,
                'transfer_id' => $entry->transfer_id,
                'waiting_since' => $entry->enqueued_at?->toIso8601String(),
                'expires_at' => $entry->expires_at?->toIso8601String(),
            ] + ($entry->transfer !== null ? $this->screenPop($entry->transfer, $secrets) : [])),
            'today' => $today,
            'now' => now()->toIso8601String(),
        ]);
    }

    /** Agent sets Available / Break / Offline (On Call is detected, never set). */
    public function status(Request $request, TransferService $service): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Agent::MANUAL_STATUSES)],
        ]);

        $service->setAgentStatus($this->agent(), $validated['status']);

        return response()->json(['presence' => AgentPresence::forAgent($this->agent())]);
    }

    /** Softphone heartbeat: keeps the agent Online while the page is open. */
    public function heartbeat(Request $request, TransferService $service): JsonResponse
    {
        $validated = $request->validate([
            'device_registered' => ['required', 'boolean'],
        ]);

        $service->heartbeat($this->agent(), (bool) $validated['device_registered']);

        return response()->json(['ok' => true]);
    }

    public function hangUp(Transfer $transfer, TransferService $service): JsonResponse
    {
        $this->ensureOwnTransfer($transfer);
        $service->agentHangUp($transfer);

        return response()->json(['ok' => true]);
    }

    /** Demo mode only: answer or decline a ringing transfer without Twilio. */
    public function demo(Transfer $transfer, string $action, TransferService $service): JsonResponse
    {
        $this->ensureOwnTransfer($transfer);

        if (TwilioConfig::isLive()) {
            abort(404);
        }

        try {
            $service->onAgentLeg($transfer, $action === 'answer' ? 'answered' : 'busy');
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Screen-pop for one transfer. The intake comes from the transfer's own
     * one-time secret (redeemed once, for this agent only). If it cannot be
     * redeemed the pop shows an error — never another client's data.
     *
     * @return array<string, mixed>
     */
    protected function screenPop(Transfer $transfer, OneTimeSecretService $secrets): array
    {
        try {
            $handoff = $secrets->intakeForAgent($transfer, Auth::user());
            $intake = $handoff['intake'];
            $error = null;
        } catch (RuntimeException $exception) {
            $handoff = ['source' => 'blocked'];
            $intake = [];
            $error = $exception->getMessage();
        }

        $call = $transfer->liveCall;

        return [
            'transfer' => TelephonyPresenter::transfer($transfer),
            'handoff_source' => $handoff['source'],
            'handoff_error' => $error,
            'client_name' => $intake['client_name'] ?? null,
            'phone' => PhoneNumber::display($intake['phone'] ?? null),
            'state' => $intake['state'] ?? null,
            'coverage' => TelephonyPresenter::money($intake['coverage_amount'] ?? null),
            'vendor' => $intake['vendor'] ?? null,
            'vendor_user' => $intake['vendor_user'] ?? null,
            'lead_source' => $intake['lead_source'] ?? null,
            'campaign' => $intake['campaign'] ?? null,
            'vendor_reference' => $intake['vendor_reference'] ?? null,
            'notes' => $intake['notes'] ?? null,
            'vendor_on_line' => (bool) $call?->vendor_connected,
            'prospect_on_hold' => (bool) $call?->prospect_on_hold,
            'call_connected_at' => $call?->connected_at?->toIso8601String(),
        ];
    }

    protected function agent(): Agent
    {
        $agent = Auth::user()->agent;

        if ($agent === null) {
            abort(403, 'Your user has no agent profile. Ask the Owner to add you under Agents.');
        }

        return $agent;
    }

    protected function ensureOwnTransfer(Transfer $transfer): void
    {
        if ($transfer->agent_id !== $this->agent()->id) {
            abort(403, 'That call belongs to another agent.');
        }
    }
}
