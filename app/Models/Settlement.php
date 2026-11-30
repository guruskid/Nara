<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\SettlementStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Settlement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => SettlementStatus::class,
            'gross_currency' => Currency::class,
            'settlement_currency' => Currency::class,
            'gross_minor' => 'integer',
            'commission_minor' => 'integer',
            'provider_fee_minor' => 'integer',
            'net_minor' => 'integer',
            'exchange_rate' => 'string',
            'attempts' => 'integer',
            'initiated_at' => 'datetime',
            'completed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $settlement): void {
            if (! $settlement->isDirty('status')) {
                return;
            }

            $from = SettlementStatus::tryFrom((string) $settlement->getRawOriginal('status'));
            $to = $settlement->getAttribute('status');

            if (! $from instanceof SettlementStatus || ! $to instanceof SettlementStatus) {
                return;
            }

            if (! $from->canTransitionTo($to)) {
                throw InvalidStatusTransitionException::forSettlement($settlement, $from, $to);
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function netMoney(): Money
    {
        return Money::fromMinor($this->net_minor, $this->settlement_currency);
    }

    public function grossMoney(): Money
    {
        return Money::fromMinor($this->gross_minor, $this->gross_currency);
    }
}
