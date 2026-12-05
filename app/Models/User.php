<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'profile_photo_path',
        'password',
        'password_text',
        'team_id',
        'status',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'password_text',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function agent(): HasOne
    {
        return $this->hasOne(Agent::class);
    }

    public function vendorUsers(): HasMany
    {
        return $this->hasMany(VendorUser::class);
    }

    public function retentionCases(): HasMany
    {
        return $this->hasMany(RetentionCase::class, 'officer_id');
    }

    public function dialLogs(): HasMany
    {
        return $this->hasMany(DialLog::class, 'officer_id');
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * URL of the user's profile photo, or the default avatar when no
     * photo was uploaded. The default lives in public/images so it
     * works with no extra setup.
     */
    public function profilePhotoUrl(): string
    {
        if ($this->profile_photo_path && file_exists(public_path($this->profile_photo_path))) {
            return asset($this->profile_photo_path);
        }

        return asset('images/default-avatar.png');
    }

    /**
     * Store an uploaded profile photo under public/uploads and return
     * its relative path for the profile_photo_path column.
     */
    public static function storeProfilePhoto(UploadedFile $file): string
    {
        $name = 'user-'.Str::uuid().'.'.$file->extension();
        $file->move(public_path('uploads/profile-photos'), $name);

        return 'uploads/profile-photos/'.$name;
    }

    /**
     * Delete the user's uploaded photo file, if any. The default
     * avatar is a shared asset and is never deleted.
     */
    public function deleteProfilePhoto(): void
    {
        if ($this->profile_photo_path && file_exists(public_path($this->profile_photo_path))) {
            @unlink(public_path($this->profile_photo_path));
        }
    }
}
