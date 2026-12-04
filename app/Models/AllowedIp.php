<?php

namespace App\Models;

use Database\Factories\AllowedIpFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AllowedIp extends Model
{
    /** @use HasFactory<AllowedIpFactory> */
    use HasFactory;

    protected $fillable = [
        'ip_address', 'label', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The login gate, strict: a login is allowed only when the IP is
     * listed AND its status is active. An empty list, or a row whose
     * status is inactive, means nobody can log in from that IP — even
     * with the right password. Recovery from a lockout is only through
     * the database (add the IP row directly, e.g. in phpMyAdmin).
     */
    public static function allowsIp(string $ip): bool
    {
        return static::where('is_active', true)
            ->where('ip_address', $ip)
            ->exists();
    }
}
