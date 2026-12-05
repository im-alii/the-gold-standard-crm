<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    protected $fillable = [
        'client_name', 'callback_number', 'state', 'coverage_amount',
        'lead_source', 'campaign', 'vendor_id', 'vendor_user_id',
        'vendor_reference', 'notes', 'status', 'consent_given',
        'communication_preferences',
    ];

    protected function casts(): array
    {
        return [
            'coverage_amount' => 'decimal:2',
            'consent_given' => 'boolean',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vendorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_user_id');
    }

    public function policies(): HasMany
    {
        return $this->hasMany(Policy::class);
    }
}
