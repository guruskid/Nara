<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VirtualAccount extends Model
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
            'currency' => Currency::class,
            'expected_amount_minor' => 'integer',
            'expires_at' => 'datetime',
            'expired_at' => 'datetime',
            'payment_instructions' => 'array',
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function accountNumber(): string
    {
        return (string) $this->account_number_encrypted;
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function expectedAmount(): ?Money
    {
        if ($this->expected_amount_minor === null) {
            return null;
        }

        return Money::fromMinor($this->expected_amount_minor, $this->currency);
    }
}
