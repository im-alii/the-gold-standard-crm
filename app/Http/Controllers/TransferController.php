<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Lead;
use App\Models\LiveCall;
use App\Models\Transfer;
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
 * Vendor Transfer Desk (spec §3.1-§3.7, §10): intake, live prospect
 * call, eligible agents with live presence, Transfer Now / Add to Queue,
 * warm-transfer script, hold, leave, cancel/redirect.
 */
class TransferController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            // Owner/VP may open the desk read-only (transfers.view.all).
            new Middleware('permission:transfers.create|transfers.view.all', only: ['desk', 'state']),
            new Middleware('permission:transfers.create', except: ['desk', 'state']),
        ];
    }

    public function desk(): View
    {
        $user = Auth::user();
        $vendorIds = $user->vendorUsers()->pluck('vendor_id');

        $leads = Lead::whereIn('vendor_id', $vendorIds)
            ->latest()
            ->take(25)
            ->get(['id', 'client_name', 'state', 'coverage_amount', 'callback_number']);

        return view('transfers.desk', [
            'canCreate' => $user->can('transfers.create') && $vendorIds->isNotEmpty(),
            'leads' => $leads,
            'states' => Lead::US_STATES,
            'twilioLive' => TwilioConfig::isLive(),
            'softphoneReady' => TwilioConfig::isLive() && TwilioConfig::hasApiKey(),
            'secretsReady' => OneTimeSecretService::isConfigured(),
            'sharedDid' => PhoneNumber::display(TwilioConfig::sharedDid()),
            'userPhone' => PhoneNumber::display($user->phone),
            'vendorName' => $user->vendorUsers()->with('vendor:id,name')->first()?->vendor?->name,
        ]);
    }

    /** Live desk data, polled every 2 seconds. */
    public function state(Request $request, TransferService $service): JsonResponse
    {
        $service->sweepThrottled();

        $user = Auth::user();
        $vendorIds = $user->vendorUsers()->pluck('vendor_id');

        $call = LiveCall::where('vendor_user_id', $user->id)
            ->where(fn ($query) => $query->active()->orWhere('ended_at', '>=', now()->subSeconds(20)))
            ->latest('id')
            ->first();

        $state = $call?->lead?->state ?? strtoupper((string) $request->query('state', ''));
        $agents = $state !== '' && array_key_exists($state, Lead::US_STATES)
            ? $service->eligibleAgents($state)->map(fn (Agent $agent) => TelephonyPresenter::agent($agent, $agent->presence))->values()
            : collect();

        $recent = Transfer::whereHas('liveCall', fn ($query) => $query->where('vendor_user_id', $user->id))
            ->orWhere(fn ($query) => $query->whereNull('live_call_id')->whereIn('vendor_id', $vendorIds))
            ->with(['lead:id,client_name,state', 'agent.user:id,name'])
            ->latest('id')
            ->take(10)
            ->get()
            ->map(fn (Transfer $transfer) => [
                'id' => $transfer->id,
                'time' => $transfer->created_at?->format('H:i'),
                'client' => $transfer->lead?->client_name,
                'state' => $transfer->lead?->state,
                'agent' => $transfer->agent?->user?->name,
                'type' => $transfer->transfer_type === 'queued' ? 'Queued' : 'Direct',
                'status' => $transfer->statusLabel(),
                'badge' => $transfer->statusBadgeClass(),
                'reason' => $transfer->failure_reason,
            ]);

        $script = null;

        if ($call !== null) {
            $agentName = $call->openTransfer()?->agent?->user?->name;
            $script = TelephonySettings::renderScript([
                'agent' => $agentName,
                'client' => $call->lead?->client_name,
                'coverage' => TelephonyPresenter::money($call->lead?->coverage_amount),
                'state' => Lead::US_STATES[$call->lead?->state] ?? $call->lead?->state,
            ]);
        }

        return response()->json([
            'call' => $call !== null ? TelephonyPresenter::call($call) : null,
            'state' => $state,
            'agents' => $agents,
            'recent' => $recent,
            'script' => $script,
            'now' => now()->toIso8601String(),
        ]);
    }

    /** Intake (spec §3.1): no SSN or bank data is collected. */
    public function storeLead(Request $request): JsonResponse
    {
        $vendorId = Auth::user()->vendorUsers()->value('vendor_id');

        if ($vendorId === null) {
            return response()->json(['message' => 'Your user is not linked to a vendor company.'], 403);
        }

        $validated = $request->validate([
            'client_name' => ['required', 'string', 'max:120'],
            'callback_number' => ['required', 'string', 'max:30'],
            'state' => ['required', Rule::in(array_keys(Lead::US_STATES))],
            'coverage_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'lead_source' => ['nullable', 'string', 'max:120'],
            'campaign' => ['nullable', 'string', 'max:120'],
            'vendor_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'consent_given' => ['nullable', 'boolean'],
        ]);

        $phone = PhoneNumber::toE164($validated['callback_number']);

        if ($phone === null) {
            return response()->json(['message' => 'Enter a valid US phone number (10 digits).', 'errors' => ['callback_number' => ['Enter a valid US phone number (10 digits).']]], 422);
        }

        $lead = Lead::create([
            ...$validated,
            'callback_number' => $phone,
            'consent_given' => $request->boolean('consent_given'),
            'vendor_id' => $vendorId,
            'vendor_user_id' => Auth::id(),
            'status' => 'new',
        ]);

        return response()->json([
            'lead' => [
                'id' => $lead->id,
                'client_name' => $lead->client_name,
                'state' => $lead->state,
                'phone' => PhoneNumber::display($lead->callback_number),
            ],
        ], 201);
    }

    /** Dial the prospect (browser softphone, callback to my phone, or my dialer). */
    public function startCall(Request $request, TransferService $service): JsonResponse
    {
        $validated = $request->validate([
            'lead_id' => ['required', 'integer', 'exists:leads,id'],
            'mode' => ['required', Rule::in(['browser', 'phone', 'dialer'])],
        ]);

        $lead = Lead::findOrFail($validated['lead_id']);

        if (! Auth::user()->vendorUsers()->pluck('vendor_id')->contains($lead->vendor_id)) {
            abort(403, 'That lead does not belong to your vendor.');
        }

        try {
            $call = $service->startCall(Auth::user(), $lead, $validated['mode']);
        } catch (RuntimeException $exception) {
            return $this->error($exception);
        }

        return response()->json(['call' => TelephonyPresenter::call($call)], 201);
    }

    /** Transfer Now / Add to Queue for the vendor's live call. */
    public function store(Request $request, TransferService $service): JsonResponse
    {
        $validated = $request->validate([
            'live_call_id' => ['required', 'integer', 'exists:live_calls,id'],
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'action' => ['required', Rule::in(['transfer_now', 'queue'])],
            'request_id' => ['nullable', 'string', 'max:64'],
        ]);

        $call = LiveCall::findOrFail($validated['live_call_id']);
        $this->authorizeCall($call);

        try {
            $transfer = $service->createTransfer(
                $call,
                Agent::findOrFail($validated['agent_id']),
                $validated['action'] === 'queue' ? 'queued' : 'direct',
                $validated['request_id'] ?? null,
            );
        } catch (RuntimeException $exception) {
            return $this->error($exception);
        }

        return response()->json(['transfer' => TelephonyPresenter::transfer($transfer)], 201);
    }

    /** Cancel a ringing/queued transfer so the vendor can redirect. */
    public function cancel(Transfer $transfer, TransferService $service): JsonResponse
    {
        $this->authorizeCall($transfer->liveCall);

        try {
            $service->cancelTransfer($transfer, 'Cancelled by the vendor.');
        } catch (RuntimeException $exception) {
            return $this->error($exception);
        }

        return response()->json(['transfer' => TelephonyPresenter::transfer($transfer->fresh())]);
    }

    public function acknowledge(Transfer $transfer, TransferService $service): JsonResponse
    {
        $this->authorizeCall($transfer->liveCall);
        $service->acknowledgeScript($transfer);

        return response()->json(['ok' => true]);
    }

    public function hold(Request $request, LiveCall $liveCall, TransferService $service): JsonResponse
    {
        $this->authorizeCall($liveCall);
        $validated = $request->validate(['hold' => ['required', 'boolean']]);

        try {
            $service->setHold($liveCall, (bool) $validated['hold']);
        } catch (RuntimeException $exception) {
            return $this->error($exception);
        }

        return response()->json(['call' => TelephonyPresenter::call($liveCall->fresh())]);
    }

    public function leave(Request $request, LiveCall $liveCall, TransferService $service): JsonResponse
    {
        $this->authorizeCall($liveCall);
        $validated = $request->validate([
            'acknowledged' => ['nullable', 'boolean'],
            'recall' => ['nullable', 'boolean'],
        ]);

        try {
            $service->vendorLeave($liveCall, (bool) ($validated['acknowledged'] ?? false), (bool) ($validated['recall'] ?? false));
        } catch (RuntimeException $exception) {
            return $this->error($exception);
        }

        return response()->json(['call' => TelephonyPresenter::call($liveCall->fresh())]);
    }

    public function endCall(LiveCall $liveCall, TransferService $service): JsonResponse
    {
        $this->authorizeCall($liveCall);
        $service->endCall($liveCall);

        return response()->json(['call' => TelephonyPresenter::call($liveCall->fresh())]);
    }

    /** Only the vendor user who placed the call (or the Owner) controls it. */
    protected function authorizeCall(?LiveCall $call): void
    {
        $user = Auth::user();

        if ($call === null || ($call->vendor_user_id !== $user->id && ! $user->hasRole('Owner'))) {
            abort(403, 'That call does not belong to you.');
        }
    }

    protected function error(RuntimeException $exception): JsonResponse
    {
        return response()->json(['message' => $exception->getMessage()], 422);
    }
}
