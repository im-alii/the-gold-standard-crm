<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\LiveCall;
use App\Models\QueueEntry;
use App\Models\Transfer;
use App\Services\Telephony\AgentPresence;
use App\Services\Telephony\TelephonyPresenter;
use App\Services\Telephony\TransferService;
use App\Services\Telephony\TwilioConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Owner live view (spec §3.4, §3.7): every live vendor/agent connection,
 * presence, ring/answer times, queue depth and longest wait, with the
 * Owner's controls (force Offline, pause queue, capacity).
 */
class LiveBoardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:transfers.view.all', only: ['index', 'state']),
            new Middleware('permission:queue.manage', only: ['updateAgent']),
        ];
    }

    public function index(): View
    {
        return view('telephony.live', [
            'canManage' => Auth::user()->can('queue.manage'),
            'twilioLive' => TwilioConfig::isLive(),
        ]);
    }

    public function state(TransferService $service): JsonResponse
    {
        $service->sweepThrottled();

        $agents = Agent::with(['user:id,name,status', 'team:id,name', 'licenses:id,agent_id,state'])
            ->orderBy('id')
            ->get();

        $presence = AgentPresence::forAgents($agents);

        $calls = LiveCall::active()
            ->with(['lead:id,client_name,state', 'vendor:id,name', 'vendorUser:id,name'])
            ->latest('id')
            ->get()
            ->map(function (LiveCall $call) {
                $transfer = $call->openTransfer();

                return [
                    'id' => $call->id,
                    'client' => $call->lead?->client_name,
                    'state' => $call->lead?->state,
                    'vendor' => $call->vendor?->name,
                    'vendor_user' => $call->vendorUser?->name,
                    'vendor_on_line' => $call->vendor_connected,
                    'on_hold' => $call->prospect_on_hold,
                    'status' => $call->status,
                    'connected_at' => $call->connected_at?->toIso8601String(),
                    'started_at' => $call->started_at?->toIso8601String(),
                    'transfer' => $transfer !== null ? TelephonyPresenter::transfer($transfer) : null,
                ];
            });

        $queued = QueueEntry::where('status', 'waiting')
            ->with(['transfer.lead:id,client_name,state', 'transfer.vendor:id,name', 'agent.user:id,name'])
            ->orderBy('enqueued_at')
            ->get()
            ->map(fn (QueueEntry $entry) => [
                'client' => $entry->transfer?->lead?->client_name,
                'state' => $entry->transfer?->lead?->state,
                'vendor' => $entry->transfer?->vendor?->name,
                'agent' => $entry->agent?->user?->name,
                'waiting_since' => $entry->enqueued_at?->toIso8601String(),
                'expires_at' => $entry->expires_at?->toIso8601String(),
            ]);

        $todayTransfers = Transfer::where('created_at', '>=', now()->startOfDay());
        $total = (clone $todayTransfers)->count();
        $connected = (clone $todayTransfers)->whereIn('status', ['joined', 'vendor_left', 'completed'])->count();

        $recent = Transfer::with(['lead:id,client_name,state', 'vendor:id,name', 'agent.user:id,name'])
            ->latest('id')
            ->take(12)
            ->get()
            ->map(fn (Transfer $transfer) => [
                'id' => $transfer->id,
                'time' => $transfer->created_at?->format('H:i'),
                'client' => $transfer->lead?->client_name,
                'state' => $transfer->lead?->state,
                'vendor' => $transfer->vendor?->name,
                'agent' => $transfer->agent?->user?->name,
                'type' => $transfer->transfer_type === 'queued' ? 'Queued' : 'Direct',
                'status' => $transfer->statusLabel(),
                'badge' => $transfer->statusBadgeClass(),
                'ring_seconds' => $transfer->ringing_at && $transfer->answered_at ? (int) $transfer->ringing_at->diffInSeconds($transfer->answered_at) : null,
                'reason' => $transfer->failure_reason,
            ]);

        return response()->json([
            'agents' => $agents->map(fn (Agent $agent) => TelephonyPresenter::agent($agent, $presence[$agent->id]))->values(),
            'calls' => $calls,
            'queued' => $queued,
            'recent' => $recent,
            'stats' => [
                'live_calls' => $calls->count(),
                'available' => collect($presence)->where('state', 'available')->count(),
                'agents' => $agents->count(),
                'waiting' => $queued->count(),
                'longest_wait_since' => $queued->first()['waiting_since'] ?? null,
                'transfers_today' => $total,
                'connected_rate' => $total > 0 ? (int) round($connected / $total * 100) : null,
            ],
            'now' => now()->toIso8601String(),
        ]);
    }

    /** Owner controls: force a status, pause/resume the queue, set capacity. */
    public function updateAgent(Request $request, Agent $agent, TransferService $service): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(Agent::MANUAL_STATUSES)],
            'queue_open' => ['nullable', 'boolean'],
            'queue_capacity' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        if (array_key_exists('queue_open', $validated) && $validated['queue_open'] !== null) {
            $agent->update(['queue_open' => (bool) $validated['queue_open']]);
        }

        if (! empty($validated['queue_capacity'])) {
            $agent->update(['queue_capacity' => (int) $validated['queue_capacity']]);
        }

        if (! empty($validated['status'])) {
            $service->setAgentStatus($agent, $validated['status'], 'owner');
        }

        return response()->json(['presence' => AgentPresence::forAgent($agent->fresh(['user']))]);
    }
}
