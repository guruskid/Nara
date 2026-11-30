<?php

namespace App\Models;

use App\Enums\AdminRole;
use App\Notifications\AdminResetPasswordNotification;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class AdminUser extends Authenticatable
{
    use Notifiable;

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
            'password' => 'hashed',
            'role' => AdminRole::class,
            'mfa_secret_encrypted' => 'encrypted',
            'mfa_recovery_codes_encrypted' => 'encrypted:array',
            'mfa_enabled' => 'boolean',
            'mfa_email_enabled' => 'boolean',
            'is_active' => 'boolean',
            'session_version' => 'integer',
            'last_login_at' => 'datetime',
        ];
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new AdminResetPasswordNotification($token));
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(AdminActivityLog::class);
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

    public function canManageSettings(): bool
    {
        return $this->role->canManageSettings();
    }

    public function canManageMoney(): bool
    {
        return $this->role->canManageMoney();
    }

    public function canViewSensitiveData(): bool
    {
        return $this->role->canViewSensitiveData();
    }

    public function canReviewKyc(): bool
    {
        return $this->role->canReviewKyc();
    }

    public function canViewRiskIntelligence(): bool
    {
        return $this->role->canViewRiskIntelligence();
    }

    public function canManageRisk(): bool
    {
        return $this->role->canManageRisk();
    }

    public function isReadOnly(): bool
    {
        return $this->role->isReadOnly();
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
}
