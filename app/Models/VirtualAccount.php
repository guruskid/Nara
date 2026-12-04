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
        'account_number_hash',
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
            'retired_at' => 'datetime',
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
        return $this->status === 'active' && $this->retired_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function isRetired(): bool
    {
        return $this->retired_at !== null || $this->status === 'retired';
    }

    /**
     * Stable fingerprint that does not depend on the bank code, so webhook
     * payloads without a bank code can still resolve the receiving account.
     */
    public static function fingerprintFor(string $provider, string $currency, string $accountNumber): string
    {
        return hash('sha256', implode('|', [$provider, strtoupper($currency), trim($accountNumber)]));
    }

    public function expectedAmount(): ?Money
    {
        if ($this->expected_amount_minor === null) {
            return null;
        }

        return Money::fromMinor($this->expected_amount_minor, $this->currency);
    }
}
