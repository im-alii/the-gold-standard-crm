<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallLeg extends Model
{
    protected $fillable = ['transfer_id', 'live_call_id', 'leg', 'call_sid', 'started_at', 'ended_at', 'result'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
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
