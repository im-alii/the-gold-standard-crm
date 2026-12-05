<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Policy extends Model
{
    protected $fillable = [
        'lead_id', 'transfer_id', 'vendor_id', 'agent_id', 'vp_id',
        'carrier_id', 'product_id', 'carrier_name', 'product_name',
        'face_amount', 'periodic_premium', 'payment_frequency', 'calculated_ap',
        'initial_draft_date', 'submitted_date', 'carrier_reference', 'effective_date',
        'app_status', 'policy_status', 'commission_status', 'last_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'face_amount' => 'decimal:2',
            'periodic_premium' => 'decimal:2',
            'calculated_ap' => 'decimal:2',
            'initial_draft_date' => 'date',
            'submitted_date' => 'date',
            'effective_date' => 'date',
            'last_verified_at' => 'datetime',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function vp(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vp_id');
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function commission(): HasOne
    {
        return $this->hasOne(Commission::class);
    }

    public function retentionCases(): HasMany
    {
        return $this->hasMany(RetentionCase::class);
    }

    public function chargebacks(): HasMany
    {
        return $this->hasMany(Chargeback::class);
    }

    public function recoveryCases(): HasMany
    {
        return $this->hasMany(RecoveryCase::class);
    }

    /** AP = periodic premium x periods per year (monthly x12, quarterly x4, semiannual x2, annual x1). */
    public static function calculateAp(float $periodicPremium, string $frequency): float
    {
        $periods = match (strtolower($frequency)) {
            'monthly' => 12,
            'quarterly' => 4,
            'semiannual' => 2,
            'annual' => 1,
            default => 12,
        };

        return round($periodicPremium * $periods, 2);
    }
}
