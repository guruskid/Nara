<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BeneficiaryBankAccount extends Model
{
    protected $guarded = [];

    protected $hidden = ['account_number_encrypted'];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'is_primary' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function accountNumber(): string
    {
        return (string) $this->account_number_encrypted;
    }

    public function maskedAccountNumber(): string
    {
        return '••••••'.$this->account_number_last4;
    }
}
