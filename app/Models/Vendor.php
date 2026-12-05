<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    protected $fillable = ['name', 'contact_name', 'contact_email', 'contact_phone', 'pay_rule_ref', 'status'];

    public function vendorUsers(): HasMany
    {
        return $this->hasMany(VendorUser::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'vendor_users');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(Policy::class);
    }
}
