<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentLicense extends Model
{
    protected $fillable = ['agent_id', 'state', 'carrier_id', 'expires_at', 'suspended'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'date',
            'suspended' => 'boolean',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class);
    }
}
