<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrencyQuote extends Model
{
    protected $guarded = [];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return [
            'source_currency' => Currency::class,
            'destination_currency' => Currency::class,
            'source_amount_minor' => 'integer',
            'destination_amount_minor' => 'integer',
            'rate' => 'string',
            'provider_fee_minor' => 'integer',
            'expires_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function destinationMoney(): ?Money
    {
        if ($this->destination_amount_minor === null) {
            return null;
        }

        return Money::fromMinor($this->destination_amount_minor, $this->destination_currency);
    }
}
