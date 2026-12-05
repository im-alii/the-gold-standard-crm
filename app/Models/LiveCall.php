<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One real prospect phone call, held in a single Twilio conference from
 * the vendor's dial until hang-up. Transfers bring agents into it.
 */
class LiveCall extends Model
{
    /** Statuses after which the call is over and nothing can join it. */
    public const ENDED_STATUSES = ['ended', 'failed'];

    protected $fillable = [
        'lead_id', 'vendor_id', 'vendor_user_id', 'conference_name', 'conference_sid',
        'vendor_mode', 'vendor_call_sid', 'prospect_call_sid', 'transfer_code', 'status',
        'vendor_connected', 'prospect_connected', 'prospect_on_hold', 'recall_vendor',
        'failure_reason', 'recording_url', 'started_at', 'connected_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'vendor_connected' => 'boolean',
            'prospect_connected' => 'boolean',
            'prospect_on_hold' => 'boolean',
            'recall_vendor' => 'boolean',
            'started_at' => 'datetime',
            'connected_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vendorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_user_id');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class);
    }

    /** The one transfer that is still in play (queued, ringing or connected). */
    public function openTransfer(): ?Transfer
    {
        return $this->transfers()
            ->whereIn('status', Transfer::OPEN_STATUSES)
            ->latest('id')
            ->first();
    }

    public function callLegs(): HasMany
    {
        return $this->hasMany(CallLeg::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TransferEvent::class);
    }

    public function isEnded(): bool
    {
        return in_array($this->status, self::ENDED_STATUSES, true);
    }

    /** True once the prospect is on the line and can be transferred. */
    public function isLive(): bool
    {
        return $this->status === 'live' && $this->prospect_connected;
    }

    public function scopeActive($query)
    {
        return $query->whereNotIn('status', self::ENDED_STATUSES);
    }

    public function durationSeconds(): ?int
    {
        if ($this->connected_at === null) {
            return null;
        }

        return (int) $this->connected_at->diffInSeconds($this->ended_at ?? now());
    }
}
