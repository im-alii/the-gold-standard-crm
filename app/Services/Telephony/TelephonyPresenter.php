<?php

namespace App\Services\Telephony;

use App\Models\Agent;
use App\Models\LiveCall;
use App\Models\Transfer;
use App\Models\TransferEvent;

/**
 * Shapes live-call data for the JSON endpoints behind the desk,
 * workstation and live board. Only fields the viewer's role may see.
 */
class TelephonyPresenter
{
    /**
     * Step tracker shown on the vendor desk (spec §10 screen states):
     * TRANSFER NOW: Reserved → Agent Ringing → Agent Joined → Warm Intro → Vendor Exits.
     * QUEUE: Queued → Waiting on hold → Agent Ringing → Agent Joined → Vendor Exits.
     *
     * @return list<array{key: string, label: string, state: string}>
     */
    public static function steps(Transfer $transfer): array
    {
        $keys = $transfer->isQueued()
            ? ['queued' => 'Queued', 'waiting' => 'Waiting / hold', 'ringing' => 'Agent ringing', 'joined' => 'Agent joined', 'exit' => 'Vendor exits']
            : ['reserved' => 'Reserved', 'ringing' => 'Agent ringing', 'joined' => 'Agent joined', 'intro' => 'Warm intro', 'exit' => 'Vendor exits'];

        $reached = match ($transfer->status) {
            'queued' => $transfer->isQueued() ? 'waiting' : 'reserved',
            'reserved' => $transfer->isQueued() ? 'waiting' : 'reserved',
            'ringing' => 'ringing',
            'joined' => $transfer->script_acknowledged_at ? ($transfer->isQueued() ? 'joined' : 'intro') : 'joined',
            'vendor_left', 'completed' => 'exit',
            default => null,
        };

        $failed = in_array($transfer->status, ['failed', 'cancelled', 'abandoned', 'expired'], true);
        $steps = [];
        $passed = true;

        foreach ($keys as $key => $label) {
            $state = $failed ? 'failed' : ($passed ? 'done' : 'todo');

            if ($key === $reached) {
                $state = 'current';
                $passed = false;
            }

            $steps[] = ['key' => $key, 'label' => $label, 'state' => $state];
        }

        if (! $failed && $reached === null) {
            foreach ($steps as $index => $step) {
                $steps[$index]['state'] = 'todo';
            }
        }

        return $steps;
    }

    /**
     * @return array<string, mixed>
     */
    public static function transfer(Transfer $transfer): array
    {
        $transfer->loadMissing(['agent.user', 'queueEntry']);
        $entry = $transfer->queueEntry;
        $position = null;

        if ($entry !== null && $entry->status === 'waiting') {
            $position = $entry->newQuery()
                ->where('agent_id', $entry->agent_id)
                ->where('status', 'waiting')
                ->where(fn ($query) => $query->where('position', '<', $entry->position)
                    ->orWhere(fn ($same) => $same->where('position', $entry->position)->where('id', '<', $entry->id)))
                ->count() + 1;
        }

        return [
            'id' => $transfer->id,
            'type' => $transfer->transfer_type,
            'status' => $transfer->status,
            'label' => $transfer->statusLabel(),
            'badge' => $transfer->statusBadgeClass(),
            'open' => $transfer->isOpen(),
            'connected' => $transfer->isConnected(),
            'agent_id' => $transfer->agent_id,
            'agent' => $transfer->agent?->user?->name,
            'queue_position' => $position,
            'waiting_since' => $entry?->enqueued_at?->toIso8601String(),
            'expires_at' => $entry?->expires_at?->toIso8601String(),
            'script_acknowledged' => $transfer->script_acknowledged_at !== null,
            'failure_reason' => $transfer->failure_reason,
            'steps' => self::steps($transfer),
            'ringing_at' => $transfer->ringing_at?->toIso8601String(),
            'created_at' => $transfer->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function call(LiveCall $call): array
    {
        $call->loadMissing(['lead', 'vendor', 'vendorUser']);
        $open = $call->openTransfer();
        $last = $open ?? $call->transfers()->latest('id')->first();

        $events = TransferEvent::where('live_call_id', $call->id)
            ->latest('id')
            ->take(8)
            ->get(['event', 'detail', 'created_at'])
            ->map(fn (TransferEvent $event) => [
                'event' => $event->event,
                'detail' => $event->detail,
                'at' => $event->created_at?->toIso8601String(),
            ]);

        return [
            'id' => $call->id,
            'status' => $call->status,
            'mode' => $call->vendor_mode,
            'transfer_code' => $call->status === 'awaiting_dialer' ? $call->transfer_code : null,
            'vendor_connected' => $call->vendor_connected,
            'prospect_connected' => $call->prospect_connected,
            'on_hold' => $call->prospect_on_hold,
            'started_at' => $call->started_at?->toIso8601String(),
            'connected_at' => $call->connected_at?->toIso8601String(),
            'ended' => $call->isEnded(),
            'failure_reason' => $call->failure_reason,
            'vendor' => $call->vendor?->name,
            'vendor_user' => $call->vendorUser?->name,
            'lead' => [
                'id' => $call->lead?->id,
                'client_name' => $call->lead?->client_name,
                'phone' => PhoneNumber::display($call->lead?->callback_number),
                'state' => $call->lead?->state,
                'coverage' => self::money($call->lead?->coverage_amount),
            ],
            'transfer' => $last !== null ? self::transfer($last) : null,
            'events' => $events,
        ];
    }

    /**
     * @param  array<string, mixed>  $presence
     * @return array<string, mixed>
     */
    public static function agent(Agent $agent, array $presence): array
    {
        $agent->loadMissing(['user', 'team', 'licenses']);

        return [
            'id' => $agent->id,
            'name' => $agent->user?->name,
            'initials' => self::initials($agent->user?->name),
            'team' => $agent->team?->name,
            'states' => $agent->licenses->pluck('state')->unique()->sort()->values(),
            'endpoint' => $agent->endpoint,
        ] + $presence;
    }

    public static function money(mixed $amount): ?string
    {
        return $amount === null ? null : '$'.number_format((float) $amount, 0);
    }

    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return strtoupper(implode('', array_map(fn ($part) => mb_substr($part, 0, 1), array_slice($parts, 0, 2))));
    }
}
