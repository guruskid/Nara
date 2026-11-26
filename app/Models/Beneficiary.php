<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Beneficiary extends Model
{
    protected $guarded = [];

    protected $hidden = [
        'account_number_encrypted',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'verification_status' => VerificationStatus::class,
            'currency' => Currency::class,
            'verified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(PaymentOrder::class);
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
