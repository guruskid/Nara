<?php

namespace App\Models;

use App\Enums\CollectionStatus;
use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Support\Money;
use App\Support\SecureToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentOrder extends Model
{
    protected $guarded = [];

    protected $hidden = [
        'secure_token_hash',
        'public_token_hash',
        'public_token_encrypted',
        'creator_email_encrypted',
        'creator_phone_encrypted',
        'payer_email_encrypted',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'collection_currency' => Currency::class,
            'settlement_currency' => Currency::class,
            'commission_currency' => Currency::class,
            'provider_fee_currency' => Currency::class,
            'collection_amount_minor' => 'integer',
            'is_open_amount' => 'boolean',
            'settlement_amount_minor' => 'integer',
            'commission_amount_minor' => 'integer',
            'provider_fee_minor' => 'integer',
            'net_settlement_amount_minor' => 'integer',
            'exchange_rate' => 'string',
            'status' => OrderStatus::class,
            'requires_review' => 'boolean',
            'public_token_encrypted' => 'encrypted',
            'creator_email_encrypted' => 'encrypted',
            'creator_phone_encrypted' => 'encrypted',
            'payer_email_encrypted' => 'encrypted',
            'commission_snapshot' => 'array',
            'metadata' => 'array',
            'payment_expires_at' => 'datetime',
            'expiry_reminder_sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'settled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function apiClient(): BelongsTo
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function virtualAccount(): HasOne
    {
        return $this->hasOne(VirtualAccount::class)->latestOfMany();
    }

    public function virtualAccounts(): HasMany
    {
        return $this->hasMany(VirtualAccount::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentOrderEvent::class)->latest('occurred_at');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    public function confirmedCollection(): HasOne
    {
        return $this->hasOne(Collection::class)
            ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
            ->latestOfMany();
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CollectionAttempt::class);
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(Settlement::class);
    }

    public function commission(): HasOne
    {
        return $this->hasOne(Commission::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(CurrencyQuote::class);
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(CurrencyConversion::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function providerTransactions(): HasMany
    {
        return $this->hasMany(ProviderTransaction::class);
    }

    public function creatorEmail(): ?string
    {
        return $this->creator_email_encrypted;
    }

    public function payerEmail(): ?string
    {
        return $this->payer_email_encrypted;
    }

    public function creatorPhone(): ?string
    {
        return $this->creator_phone_encrypted;
    }

    public function collectionMoney(): Money
    {
        return Money::fromMinor($this->collection_amount_minor ?? 0, $this->collection_currency);
    }

    public function requestedMoney(): ?Money
    {
        if ($this->is_open_amount || $this->collection_amount_minor === null) {
            return null;
        }

        return Money::fromMinor($this->collection_amount_minor, $this->collection_currency);
    }

    public function isOpenAmount(): bool
    {
        return (bool) $this->is_open_amount;
    }

    public function displayAmount(): string
    {
        if ($this->isOpenAmount() && $this->paid_at === null) {
            return 'Open amount';
        }

        return $this->collectionMoney()->format();
    }

    public function settlementMoney(): ?Money
    {
        if ($this->settlement_amount_minor === null) {
            return null;
        }

        return Money::fromMinor($this->settlement_amount_minor, $this->settlement_currency);
    }

    public function commissionMoney(): Money
    {
        return Money::fromMinor($this->commission_amount_minor, $this->commission_currency);
    }

    public function providerFeeMoney(): Money
    {
        return Money::fromMinor($this->provider_fee_minor, $this->provider_fee_currency);
    }

    public function netSettlementMoney(): ?Money
    {
        if ($this->net_settlement_amount_minor === null) {
            return null;
        }

        return Money::fromMinor($this->net_settlement_amount_minor, $this->settlement_currency);
    }

    public function isExpired(): bool
    {
        return $this->payment_expires_at->isPast();
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [OrderStatus::Paid, OrderStatus::Processing], true) || $this->paid_at !== null;
    }

    public function isSettled(): bool
    {
        return $this->status === OrderStatus::Settled && $this->settled_at !== null;
    }

    public function canBeCancelled(): bool
    {
        return $this->status === OrderStatus::AwaitingPayment && ! $this->isPaid();
    }

    public function canSettlementDetailsChange(): bool
    {
        return ! $this->isPaid() && $this->status->acceptsPayment();
    }

    public function settlementStatus(): ?SettlementStatus
    {
        return $this->settlement?->status;
    }

    public function publicToken(): string
    {
        return (string) $this->public_token_encrypted;
    }

    public function payUrl(): string
    {
        return route('pay.show', ['token' => $this->publicToken()]);
    }

    public function receiptUrl(): string
    {
        return route('pay.receipt', ['token' => $this->publicToken()]);
    }

    public function scopeAwaitingPayment(Builder $query): Builder
    {
        return $query->where('status', OrderStatus::AwaitingPayment->value);
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereIn('status', [
            OrderStatus::AwaitingPayment->value,
            OrderStatus::Paid->value,
            OrderStatus::Processing->value,
            OrderStatus::RequiresReview->value,
        ]);
    }

    public function scopeExpiredCandidate(Builder $query): Builder
    {
        return $query->where('status', OrderStatus::AwaitingPayment->value)
            ->where('payment_expires_at', '<=', now());
    }

    public static function findBySecureToken(string $token): ?self
    {
        return static::where('secure_token_hash', SecureToken::hash($token))->first();
    }

    public static function findByPublicToken(string $token): ?self
    {
        return static::where('public_token_hash', SecureToken::hash($token))->first();
    }
}
