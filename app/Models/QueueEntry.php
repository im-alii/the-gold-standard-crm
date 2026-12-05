<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QueueEntry extends Model
{
    protected $fillable = ['transfer_id', 'agent_id', 'position', 'status', 'enqueued_at', 'expires_at', 'cancel_reason'];

    protected function casts(): array
    {
        return [
            'enqueued_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
