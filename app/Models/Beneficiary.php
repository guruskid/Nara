<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Beneficiary extends Model
{
    protected $guarded = [];

    protected $hidden = [
        'account_number_encrypted',
        'email_encrypted',
        'phone_encrypted',
        'date_of_birth_encrypted',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'email_encrypted' => 'encrypted',
            'phone_encrypted' => 'encrypted',
            'date_of_birth_encrypted' => 'encrypted',
            'verification_status' => VerificationStatus::class,
            'currency' => Currency::class,
            'verified_at' => 'datetime',
            'last_screened_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
            'risk_score' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function legalHolds(): MorphMany
    {
        return $this->morphMany(LegalHold::class, 'subject');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
    }

    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BeneficiaryBankAccount::class);
    }

    public function kycRecords(): HasMany
    {
        return $this->hasMany(BeneficiaryKycRecord::class)->latest('id');
    }

    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class)->latest('id');
    }

    public function verificationTokens(): HasMany
    {
        return $this->hasMany(BeneficiaryVerificationToken::class)->latest('id');
    }

    public function riskAssessments(): HasMany
    {
        return $this->hasMany(RiskAssessment::class)->latest('id');
    }

    public function settlementHolds(): HasMany
    {
        return $this->hasMany(SettlementHold::class)->latest('id');
    }

    /**
     * @return Collection<int, BeneficiaryBankAccount>
     */
    public function allBankAccounts(): Collection
    {
        $ids = static::query()
            ->where('beneficiary_uuid', $this->beneficiary_uuid)
            ->pluck('id');

        return BeneficiaryBankAccount::query()->whereIn('beneficiary_id', $ids)->orderByDesc('is_primary')->get();
    }

    public function email(): ?string
    {
        return $this->email_encrypted;
    }

    public function phone(): ?string
    {
        return $this->phone_encrypted;
    }

    public function isKycVerified(): bool
    {
        return $this->kyc_status === 'verified';
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->kyc_status !== 'suspended';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended' || $this->kyc_status === 'suspended';
    }

    public function accountNumber(): string
    {
        return (string) $this->account_number_encrypted;
    }

    public function maskedAccountNumber(): string
    {
        return '••••••'.$this->account_number_last4;
    }

    public function isVerified(): bool
    {
        return $this->verification_status === VerificationStatus::Verified;
    }
}
