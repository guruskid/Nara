<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedBeneficiary extends Model
{
    protected $guarded = [];

    protected $hidden = ['account_number_encrypted', 'account_number_hash'];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accountNumber(): string
    {
        return (string) $this->account_number_encrypted;
    }

    public function maskedAccountNumber(): string
    {
        return '••••'.$this->account_number_last4;
    }
}
