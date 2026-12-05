<?php

namespace App\Services\Telephony;

use App\Models\Agent;
use App\Models\QueueEntry;
use App\Models\Transfer;
use Illuminate\Support\Collection;

/**
 * Live presence of agents (spec §3.2): Available, Reserved, Ringing,
 * On Call (Queue Open / Queue Full), Break, Offline, Disabled.
 *
 * Break / Offline / Available are what the agent or Owner set. Reserved,
 * Ringing and On Call are derived from live transfers, so an agent can
 * never flip a detected active call back to Available. A browser agent
 * whose softphone stopped sending heartbeats reads as Offline.
 */
class AgentPresence
{
    /**
     * Presence for many agents with two queries in total (no N+1).
     *
     * @param  Collection<int, Agent>  $agents  (with user loaded)
     * @return array<int, array<string, mixed>>
     */
    public static function forAgents(Collection $agents): array
    {
        $ids = $agents->pluck('id');

        $lines = Transfer::whereIn('agent_id', $ids)
            ->whereIn('status', Transfer::HOLDS_AGENT_STATUSES)
            ->with('lead:id,client_name,state')
            ->latest('id')
            ->get(['id', 'agent_id', 'lead_id', 'live_call_id', 'status', 'joined_at', 'ringing_at', 'reserved_at'])
            ->keyBy('agent_id');

        $waiting = QueueEntry::whereIn('agent_id', $ids)
            ->where('status', 'waiting')
            ->selectRaw('agent_id, count(*) as total, min(enqueued_at) as oldest')
            ->groupBy('agent_id')
            ->get()
            ->keyBy('agent_id');

        $presence = [];

        foreach ($agents as $agent) {
            $presence[$agent->id] = self::compute($agent, $lines->get($agent->id), $waiting->get($agent->id));
        }

        return $presence;
    }

    /**
     * @return array<string, mixed>
     */
    public static function forAgent(Agent $agent): array
    {
        $agent->loadMissing('user');

        return self::forAgents(collect([$agent]))[$agent->id];
    }

    public static function isOnline(Agent $agent): bool
    {
        $fresh = $agent->last_seen_at !== null
            && $agent->last_seen_at->gte(now()->subSeconds(TelephonySettings::presenceTimeoutSeconds()));

        if ($agent->endpoint === 'phone') {
            return $fresh;
        }

        return $fresh && $agent->device_registered;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function compute(Agent $agent, ?Transfer $line, mixed $waitingRow): array
    {
        $waiting = (int) ($waitingRow->total ?? 0);
        $capacity = (int) $agent->queue_capacity;
        $disabled = $agent->user === null || $agent->user->isSuspended();
        $online = self::isOnline($agent);

        $state = match (true) {
            $disabled => 'disabled',
            $line !== null && in_array($line->status, Transfer::CONNECTED_STATUSES, true) => 'on_call',
            $line !== null && $line->status === 'ringing' => 'ringing',
            $line !== null => 'reserved',
            $agent->status === 'Break' => 'break',
            $agent->status === 'Offline' || ! $online => 'offline',
            default => 'available',
        };

        $holdsLine = in_array($state, ['on_call', 'ringing', 'reserved'], true);
        $queueFull = $waiting >= $capacity;

        $canQueue = $holdsLine
            && ! $disabled
            && $agent->status === 'Available'
            && $agent->queue_open
            && ! $queueFull;

        $label = match ($state) {
            'available' => 'Available',
            'reserved' => 'Reserved',
            'ringing' => 'Ringing',
            'on_call' => ! $agent->queue_open ? 'On Call · Queue Paused' : ($queueFull ? 'On Call · Queue Full' : 'On Call · Queue Open'),
            'break' => 'Break',
            'disabled' => 'Disabled',
            default => 'Offline',
        };

        $badge = match (true) {
            $state === 'available' => 'badge-status-active',
            $state === 'on_call' && ($queueFull || ! $agent->queue_open) => 'badge-status-danger',
            $holdsLine => 'badge-status-warning',
            default => 'badge-status-muted',
        };

        return [
            'state' => $state,
            'label' => $label,
            'badge' => $badge,
            'online' => $online,
            'manual_status' => $agent->status,
            'queue_open' => (bool) $agent->queue_open,
            'waiting' => $waiting,
            'capacity' => $capacity,
            'queue_full' => $queueFull,
            'oldest_wait_seconds' => isset($waitingRow->oldest) ? (int) now()->diffInSeconds($waitingRow->oldest, true) : null,
            'can_transfer_now' => $state === 'available',
            'can_queue' => $canQueue,
            'line_transfer_id' => $line?->id,
            'line_client' => $line?->lead?->client_name,
            'line_state' => $line?->lead?->state,
            'line_since' => ($line?->joined_at ?? $line?->ringing_at ?? $line?->reserved_at)?->toIso8601String(),
        ];
    }
}
