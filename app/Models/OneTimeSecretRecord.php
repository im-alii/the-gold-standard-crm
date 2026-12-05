<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OneTimeSecretRecord extends Model
{
    protected $fillable = ['transfer_id', 'provider_ref', 'secret_identifier', 'expires_at', 'redeemed_at', 'redeemed_by', 'attempts'];

    /** The share identifier never leaves the server in plain form. */
    protected $hidden = ['secret_identifier'];

    protected function casts(): array
    {
        return [
            'secret_identifier' => 'encrypted',
            'expires_at' => 'datetime',
            'redeemed_at' => 'datetime',
        ];
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function redeemedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    public function isRedeemed(): bool
    {
        return $this->redeemed_at !== null;
    }
}
