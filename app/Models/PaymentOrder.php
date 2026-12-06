<?php

namespace App\Models;

use App\Enums\CollectionStatus;
use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Support\Money;
use App\Support\SecureToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\QueryException;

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
            'risk_score' => 'integer',
            'risk_hold_until' => 'datetime',
            'public_token_encrypted' => 'encrypted',
            'creator_email_encrypted' => 'encrypted',
            'creator_phone_encrypted' => 'encrypted',
            'payer_email_encrypted' => 'encrypted',
            'commission_snapshot' => 'array',
            'metadata' => 'array',
            'payment_expires_at' => 'datetime',
            'payment_details_available_at' => 'datetime',
            'expiry_reminder_sent_at' => 'datetime',
            'expiry_notice_sent_at' => 'datetime',
            'archived_at' => 'datetime',
            'extension_count' => 'integer',
            'last_extended_at' => 'datetime',
            'creator_email_verified_at' => 'datetime',
            'paid_at' => 'datetime',
            'settled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $order): void {
            if (! $order->isDirty('status')) {
                return;
            }

            $from = OrderStatus::tryFrom((string) $order->getRawOriginal('status'));
            $to = $order->getAttribute('status');

            if (! $from instanceof OrderStatus || ! $to instanceof OrderStatus) {
                return;
            }

            if (! $from->canTransitionTo($to)) {
                throw InvalidStatusTransitionException::forOrder($order, $from, $to);
            }
        });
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

    public function reports(): HasMany
    {
        return $this->hasMany(PaymentReport::class);
    }

    public function legalHolds(): MorphMany
    {
        return $this->morphMany(LegalHold::class, 'subject');
    }

    public function riskAlerts(): HasMany
    {
        return $this->hasMany(RiskAlert::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    public function settlementHolds(): HasMany
    {
        return $this->hasMany(SettlementHold::class);
    }

    public function activeSettlementHold(): ?SettlementHold
    {
        return $this->settlementHolds()->where('hold_status', 'active')->latest('id')->first();
    }

    public function riskAssessments(): HasMany
    {
        return $this->hasMany(RiskAssessment::class);
    }

    public function payoutDestinationAssessments(): HasMany
    {
        return $this->hasMany(PayoutDestinationAssessment::class)->latest('id');
    }

    public function riskBlocksPayout(): bool
    {
        if ($this->risk_status === 'blocked' || $this->risk_status === 'review') {
            return true;
        }

        if ($this->risk_status === 'hold') {
            return $this->risk_hold_until === null || $this->risk_hold_until->isFuture();
        }

        return false;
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

    public function refundableMoney(): Money
    {
        $gross = $this->collectionMoney();
        $commission = $this->commission_currency === $this->collection_currency
            ? $this->commissionMoney()
            : Money::zero($gross->currency);
        $refundedMinor = (int) $this->refunds()
            ->whereIn('status', ['requested', 'pending', 'completed', 'successful'])
            ->where('currency', $gross->currency->value)
            ->sum('amount_minor');
        $remaining = $gross->subtract($commission)->subtract(Money::fromMinor($refundedMinor, $gross->currency));

        return $remaining->isNegative() ? Money::zero($gross->currency) : $remaining;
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

    public function hasReceivedPayment(): bool
    {
        if ($this->paid_at !== null) {
            return true;
        }

        if ($this->relationLoaded('collections')) {
            return $this->collections->isNotEmpty();
        }

        return $this->collections()->exists();
    }

    public function isSettled(): bool
    {
        return $this->status === OrderStatus::Settled && $this->settled_at !== null;
    }

    public function canBeCancelled(): bool
    {
        return $this->status === OrderStatus::AwaitingPayment && ! $this->isPaid();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function canBeKeptAlive(): bool
    {
        if ($this->isArchived() || $this->hasReceivedPayment()) {
            return false;
        }

        return $this->status === OrderStatus::Expired;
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

    /**
     * Short, unguessable code used for the shareable payment link.
     */
    public function shareCode(): string
    {
        if (filled($this->share_code)) {
            return (string) $this->share_code;
        }

        try {
            $this->forceFill(['share_code' => static::generateShareCode()])->saveQuietly();
        } catch (QueryException) {
            // Another request generated a code first; use the stored one.
            $this->refresh();
        }

        return (string) $this->share_code;
    }

    public function shortPayUrl(): string
    {
        return route('pay.short', ['code' => $this->shareCode()]);
    }

    public static function generateShareCode(): string
    {
        do {
            $code = SecureToken::generate(12);
        } while (static::query()->where('share_code', $code)->exists());

        return $code;
    }

    public function receiptUrl(): string
    {
        return route('pay.receipt', ['token' => $this->publicToken()]);
    }

    public function managementUrl(): string
    {
        return route('orders.show', ['token' => $this->publicToken()]);
    }

    public function keepAliveUrl(): string
    {
        return $this->managementUrl().'#keep-alive';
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

    public function scopeExpiredUnarchived(Builder $query): Builder
    {
        return $query
            ->where('status', OrderStatus::Expired->value)
            ->whereNull('paid_at')
            ->whereNull('archived_at');
    }

    public function scopeExpiredCandidate(Builder $query): Builder
    {
        return $query->where('status', OrderStatus::AwaitingPayment->value)
            ->where('payment_expires_at', '<=', now());
    }

    /**
     * Orders that genuinely need operator attention. Expired unpaid requests
     * are excluded so they do not clutter review queues while they wait for
     * the keep-alive grace period to end.
     */
    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $query): void {
                $query->where('requires_review', true)
                    ->orWhere('status', OrderStatus::RequiresReview->value);
            })
            ->where('status', '!=', OrderStatus::Expired->value)
            ->whereNull('archived_at');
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
