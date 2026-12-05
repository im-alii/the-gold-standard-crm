<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Carrier extends Model
{
    protected $fillable = ['name', 'code', 'status'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function agentLicenses(): HasMany
    {
        return $this->hasMany(AgentLicense::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(Policy::class);
    }

    public function commissionRates(): HasMany
    {
        return $this->hasMany(CommissionRate::class);
    }
}
