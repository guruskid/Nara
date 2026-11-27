<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $guarded = [];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret_encrypted',
        'mfa_recovery_codes_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'mfa_secret_encrypted' => 'encrypted',
            'mfa_recovery_codes_encrypted' => 'encrypted:array',
            'mfa_enabled' => 'boolean',
            'mfa_email_enabled' => 'boolean',
            'mfa_confirmed_at' => 'datetime',
            'live_access_approved_at' => 'datetime',
        ];
    }

    public function liveRequest(): HasOne
    {
        return $this->hasOne(DeveloperLiveRequest::class)->latestOfMany();
    }

    public function hasLiveAccess(): bool
    {
        return $this->live_access_status === 'approved';
    }

    public function apiClients(): HasMany
    {
        return $this->hasMany(ApiClient::class);
    }

    public function orders(): HasManyThrough
    {
        return $this->hasManyThrough(PaymentOrder::class, ApiClient::class);
    }

    public function hasMfa(): bool
    {
        return $this->mfa_enabled || $this->mfa_email_enabled;
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => strtoupper(substr($part, 0, 1)))
            ->implode('');
    }

    public function isDeveloper(): bool
    {
        return $this->role->canUseDeveloperPortal();
    }

    public function mfaSecret(): ?string
    {
        return $this->mfa_secret_encrypted;
    }

    /**
     * @return array<int, string>
     */
    public function recoveryCodes(): array
    {
        return $this->mfa_recovery_codes_encrypted ?? [];
    }
}
