<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One attempt to hand a live call to one agent: direct (Transfer Now)
 * or queued (Add to Queue behind a busy agent).
 */
class Transfer extends Model
{
    /** Still in play: holds a queue slot or the agent's line. */
    public const OPEN_STATUSES = ['reserved', 'queued', 'ringing', 'joined', 'vendor_left'];

    /** Holds the agent's single sales line (spec §3.2: one connected call at a time). */
    public const HOLDS_AGENT_STATUSES = ['reserved', 'ringing', 'joined', 'vendor_left'];

    /** The agent is talking to the prospect. */
    public const CONNECTED_STATUSES = ['joined', 'vendor_left'];

    /** Final states. 'completed' is the only successful warm transfer. */
    public const TERMINAL_STATUSES = ['completed', 'failed', 'cancelled', 'abandoned', 'expired'];

    protected $fillable = [
        'live_call_id', 'lead_id', 'vendor_id', 'agent_id', 'shared_did', 'status',
        'transfer_type', 'request_id', 'external_call_id', 'agent_call_sid', 'failure_reason',
        'reserved_at', 'ringing_at', 'answered_at', 'joined_at', 'vendor_left_at',
        'script_acknowledged_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'reserved_at' => 'datetime',
            'ringing_at' => 'datetime',
            'answered_at' => 'datetime',
            'joined_at' => 'datetime',
            'vendor_left_at' => 'datetime',
            'script_acknowledged_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function liveCall(): BelongsTo
    {
        return $this->belongsTo(LiveCall::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function callLegs(): HasMany
    {
        return $this->hasMany(CallLeg::class);
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TransferEvent::class);
    }

    public function queueEntry(): HasOne
    {
        return $this->hasOne(QueueEntry::class);
    }

    public function oneTimeSecretRecord(): HasOne
    {
        return $this->hasOne(OneTimeSecretRecord::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isConnected(): bool
    {
        return in_array($this->status, self::CONNECTED_STATUSES, true);
    }

    public function isQueued(): bool
    {
        return $this->transfer_type === 'queued';
    }

    /** Human label for tables and the live board. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            'reserved' => 'Reserved',
            'queued' => 'Queued',
            'ringing' => 'Agent ringing',
            'joined' => 'Agent joined',
            'vendor_left' => 'Transferred',
            'completed' => 'Completed',
            'failed' => 'Failed',
            'cancelled' => 'Cancelled',
            'abandoned' => 'Caller hung up',
            'expired' => 'Queue timeout',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'joined', 'vendor_left', 'completed', 'answered' => 'badge-status-active',
            'queued', 'reserved', 'ringing' => 'badge-status-warning',
            'failed', 'abandoned', 'expired' => 'badge-status-danger',
            'cancelled', 'disconnected' => 'badge-status-muted',
            default => 'badge-status-info',
        };
    }
}
