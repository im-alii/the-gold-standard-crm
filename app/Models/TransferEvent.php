<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only timeline of a live call and its transfers: reserved,
 * ringing, joined, vendor left, queued, expired, ... (spec §3.3 step 6).
 */
class TransferEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['live_call_id', 'transfer_id', 'event', 'detail'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function liveCall(): BelongsTo
    {
        return $this->belongsTo(LiveCall::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }
}
