<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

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
            'session_version' => 'integer',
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

    public function ownedOrganisations(): HasMany
    {
        return $this->hasMany(Organisation::class, 'owner_user_id');
    }

    public function organisations(): BelongsToMany
    {
        return $this->belongsToMany(Organisation::class, 'organisation_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function currentOrganisation(): ?Organisation
    {
        $selected = session('current_organisation_id');

        if ($selected !== null) {
            $organisation = $this->accessibleOrganisations()->firstWhere('id', (int) $selected);

            if ($organisation !== null) {
                return $organisation;
            }
        }

        return $this->ownedOrganisations()->first() ?? $this->organisations()->first();
    }

    public function personalOrganisation(): Organisation
    {
        $owned = $this->ownedOrganisations()->first();

        if ($owned !== null) {
            return $owned;
        }

        $name = trim((string) ($this->company_name ?: $this->name)) ?: 'Developer';

        $organisation = Organisation::create([
            'name' => $name,
            'slug' => (Str::slug($name) ?: 'developer').'-'.$this->id,
            'owner_user_id' => $this->id,
        ]);

        $organisation->members()->create([
            'user_id' => $this->id,
            'role' => 'owner',
        ]);

        return $organisation;
    }

    /**
     * @return Collection<int, Organisation>
     */
    public function accessibleOrganisations(): Collection
    {
        return Organisation::query()
            ->where('owner_user_id', $this->id)
            ->orWhereHas('members', fn ($query) => $query->where('user_id', $this->id))
            ->get();
    }

    public function accessibleApiClients(): Builder
    {
        $organisationIds = $this->accessibleOrganisations()->pluck('id');

        return ApiClient::query()->where(function (Builder $query) use ($organisationIds): void {
            $query->whereIn('organisation_id', $organisationIds->all());

            $query->orWhere(function (Builder $query): void {
                $query->whereNull('organisation_id')->where('user_id', $this->id);
            });
        });
    }

    public function canManageApiClient(ApiClient $client): bool
    {
        if ($client->organisation_id === null) {
            return $client->user_id === $this->id;
        }

        return $client->organisation?->canManage($this) ?? false;
    }

    public function savedBeneficiaries(): HasMany
    {
        return $this->hasMany(SavedBeneficiary::class);
    }

    public function deletionRequests(): HasMany
    {
        return $this->hasMany(AccountDeletionRequest::class);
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
