<?php

namespace App\Services\Orders;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProviderCapability;
use App\Events\OrderCreated;
use App\Models\PaymentOrder;
use App\Models\VirtualAccount;
use App\Services\Admin\EmergencyControlService;
use App\Services\Beneficiaries\BeneficiaryService;
use App\Services\Conversions\PricingService;
use App\Services\Notifications\NotificationService;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Payments\VirtualAccountService;
use App\Services\Risk\EmailDomainIntelligenceService;
use App\Services\Risk\FraudRiskService;
use App\Services\Risk\IdentityGraphService;
use App\Services\SettingService;
use App\Support\Money;
use App\Support\OrderCreationResult;
use App\Support\SecureToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class OrderService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly NotificationService $notifications,
        private readonly BeneficiaryService $beneficiaries,
        private readonly PricingService $pricing,
        private readonly PaymentProviderManager $providers,
        private readonly VirtualAccountService $virtualAccounts,
        private readonly OrderEventRecorder $events,
        private readonly FraudRiskService $risk,
        private readonly IdentityGraphService $identityGraph,
        private readonly EmailDomainIntelligenceService $emailIntelligence,
    ) {}

    /**
     * @param array{
     *     collection_currency: string,
     *     settlement_currency: string,
     *     amount: string,
     *     expiry_minutes: int,
     *     creator_name: string,
     *     creator_email: string,
     *     creator_phone?: string|null,
     *     customer_note?: string|null,
     *     bank_code: string,
     *     account_number: string,
     *     terms_accepted: bool,
     *     api_client_id?: int|null
     * } $data
     */
    public function create(array $data): OrderCreationResult
    {
        if ($this->emailIntelligence->isDisposableEmail((string) ($data['creator_email'] ?? ''))) {
            throw ValidationException::withMessages([
                'creator_email' => 'Temporary or disposable email addresses are not allowed. Please use a permanent email address.',
            ]);
        }

        $collectionCurrency = Currency::tryFrom(strtoupper($data['collection_currency']));
        $settlementCurrency = Currency::tryFrom(strtoupper($data['settlement_currency']));

        if ($collectionCurrency === null) {
            throw ValidationException::withMessages(['collection_currency' => 'Unsupported collection currency.']);
        }

        if ($settlementCurrency === null) {
            throw ValidationException::withMessages(['settlement_currency' => 'Unsupported settlement currency.']);
        }

        if (! $this->settings->isCurrencyEnabled($collectionCurrency)) {
            throw ValidationException::withMessages(['collection_currency' => 'This collection currency is not currently available.']);
        }

        if ($collectionCurrency === Currency::USD && ! $this->settings->usdCollectionsEnabled()) {
            throw ValidationException::withMessages(['collection_currency' => 'USD collections require an approved provider programme and are not enabled yet.']);
        }

        if ($collectionCurrency !== $settlementCurrency && $settlementCurrency !== Currency::NGN) {
            throw ValidationException::withMessages(['settlement_currency' => 'Only NGN settlement is available for cross-currency collection.']);
        }

        if ($this->settings->maintenanceMode()) {
            throw ValidationException::withMessages(['amount' => 'NARA is temporarily not accepting new payment requests. Please try again shortly.']);
        }

        if (app(EmergencyControlService::class)->enabled('pause_new_orders')) {
            throw ValidationException::withMessages(['amount' => 'New payment requests are temporarily paused. Please try again later.']);
        }

        if (app(EmergencyControlService::class)->enabled('pause_currency_'.$collectionCurrency->value)) {
            throw ValidationException::withMessages([
                'collection_currency' => $collectionCurrency->value.' collections are temporarily paused. Please choose another supported currency or try again later.',
            ]);
        }

        $isOpenAmount = blank($data['amount'] ?? null);
        $amount = $isOpenAmount ? null : Money::fromDecimal((string) $data['amount'], $collectionCurrency);

        if ($amount !== null) {
            $this->assertWithinLimits($amount);
        }

        $expiryOptions = $this->settings->expiryOptions();
        $expiryMinutes = (int) $data['expiry_minutes'];

        if (! in_array($expiryMinutes, $expiryOptions, true)) {
            throw ValidationException::withMessages(['expiry_minutes' => 'Select a valid expiry period.']);
        }

        $collectionProvider = $this->providers->forCollection($collectionCurrency);
        $requiredCapability = $collectionCurrency === Currency::USD
            ? ProviderCapability::UsdVirtualAccount
            : ProviderCapability::NgnVirtualAccount;

        if (! $collectionProvider->capabilities()->supports($requiredCapability)) {
            throw ValidationException::withMessages([
                'collection_currency' => 'The active provider cannot issue this collection account. Choose another currency or contact support.',
            ]);
        }

        if (! $collectionProvider->providerSupportsCurrency($collectionCurrency)) {
            throw ValidationException::withMessages([
                'collection_currency' => 'The active provider does not support '.$collectionCurrency->value.' collection yet. '.$this->supportedCurrencyHint(),
            ]);
        }

        if ($isOpenAmount && ! $collectionProvider->capabilities()->supports(ProviderCapability::OpenAmount)) {
            throw ValidationException::withMessages([
                'amount' => 'The active provider requires a fixed collection amount. Enter an amount or contact support for open-amount collection.',
            ]);
        }

        $beneficiary = $this->beneficiaries->verifyAndStore([
            'bank_code' => (string) $data['bank_code'],
            'bank_name' => (string) ($data['bank_name'] ?? ''),
            'account_number' => (string) $data['account_number'],
            'country' => 'NG',
        ], $settlementCurrency, (string) $data['creator_email'], (string) $data['creator_name'], $data['creator_phone'] ?? null);

        $estimate = $amount === null
            ? $this->pricing->openEstimate($collectionCurrency, $settlementCurrency)
            : $this->pricing->estimate($collectionCurrency, $settlementCurrency, $amount);

        $managementToken = SecureToken::generate();
        $publicToken = SecureToken::generate();
        $reference = $this->uniqueReference();
        $expiresAt = now()->addMinutes($expiryMinutes);

        $order = PaymentOrder::create([
            'public_reference' => $reference,
            'public_token_hash' => SecureToken::hash($publicToken),
            'public_token_encrypted' => $publicToken,
            'share_code' => PaymentOrder::generateShareCode(),
            'secure_token_hash' => SecureToken::hash($managementToken),
            'collection_currency' => $collectionCurrency->value,
            'collection_amount_minor' => $amount?->minor,
            'collection_amount' => $amount?->toDecimal(),
            'is_open_amount' => $isOpenAmount,
            'settlement_currency' => $settlementCurrency->value,
            'settlement_amount_minor' => $isOpenAmount ? null : $estimate->net->minor,
            'settlement_amount' => $isOpenAmount ? null : $estimate->net->toDecimal(),
            'exchange_rate' => $isOpenAmount ? null : $estimate->rate,
            'beneficiary_id' => $beneficiary->id,
            'api_client_id' => $data['api_client_id'] ?? null,
            'payment_provider' => $collectionProvider->slug(),
            'commission_amount_minor' => $isOpenAmount ? 0 : $estimate->commission()->minor,
            'commission_currency' => $settlementCurrency->value,
            'provider_fee_minor' => $isOpenAmount ? 0 : $estimate->providerFee()->minor,
            'provider_fee_currency' => $settlementCurrency->value,
            'net_settlement_amount_minor' => $isOpenAmount ? null : $estimate->net->minor,
            'commission_rule_id' => $estimate->breakdown->commissionRuleId,
            'commission_snapshot' => $estimate->toArray(),
            'status' => OrderStatus::AwaitingPayment->value,
            'creator_name' => $data['creator_name'],
            'creator_email_encrypted' => $data['creator_email'],
            'creator_email_hash' => hash('sha256', mb_strtolower(trim($data['creator_email']))),
            'creator_email_verified_at' => $data['creator_email_verified_at'] ?? null,
            'creator_phone_encrypted' => $data['creator_phone'] ?? null,
            'payment_expires_at' => $expiresAt,
            'customer_note' => $data['customer_note'] ?? null,
            'device_hash' => request()->attributes->get('device_hash'),
            'metadata' => [
                'terms_version' => config('nara.compliance.terms_version'),
                'terms_accepted_at' => now()->toIso8601String(),
                'quote_id' => $estimate->quote?->id,
                'provider_capabilities' => $collectionProvider->capabilities()->toArray(),
                'ip' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            ],
        ]);

        if ($estimate->quote !== null && $estimate->quote->payment_order_id === null) {
            $estimate->quote->update(['payment_order_id' => $order->id]);
        }

        $this->identityGraph->recordBeneficiary($beneficiary, $order);

        $riskStatus = $this->risk->assessOrder($order);

        if ((int) ($order->collection_amount_minor ?? 0) >= (int) config('compliance.payer_protection.warning_threshold_minor', 10000000)) {
            $order->update([
                'payment_details_available_at' => now()->addMinutes((int) config('compliance.payer_protection.cooloff_minutes', 5)),
            ]);
        }

        if ($riskStatus === 'blocked') {
            $order->update([
                'status' => OrderStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancellation_reason' => 'Blocked by risk controls.',
            ]);

            $this->events->record($order, 'risk.blocked', 'Payment request blocked by risk controls.', 'system');

            throw ValidationException::withMessages([
                'order' => 'This request cannot be processed. Please contact support.',
            ]);
        }

        $this->events->record($order, 'order.created', 'Payment request created.', 'creator', null, [
            'amount' => $amount?->toDecimal(),
            'open_amount' => $isOpenAmount,
            'currency' => $collectionCurrency->value,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        try {
            $account = $this->virtualAccounts->issue($order);
            $this->events->record($order, 'virtual_account.issued', 'Temporary collection account generated.', 'system', null, [
                'provider' => $account->provider,
                'bank' => $account->bank_name,
                'last4' => $account->account_number_last4,
            ]);
        } catch (\Throwable $exception) {
            $order->update([
                'status' => OrderStatus::Failed->value,
                'requires_review' => true,
            ]);

            $this->events->record($order, 'virtual_account.failed', 'Temporary collection account could not be generated.', 'system', null, [
                'error' => mb_substr($exception->getMessage(), 0, 1000),
            ]);

            Log::error('Unable to issue virtual account', [
                'order_id' => $order->id,
                'provider' => $collectionProvider->slug(),
                'message' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'amount' => 'We could not generate a collection account right now. No payment can be made to this request. Please try again.',
            ]);
        }

        $order->refresh()->load(['beneficiary', 'virtualAccount']);
        event(new OrderCreated($order));

        return new OrderCreationResult(
            order: $order,
            managementToken: $managementToken,
            publicToken: $publicToken,
            instructions: $order->virtualAccount?->payment_instructions ?? [],
        );
    }

    public function duplicate(PaymentOrder $order): OrderCreationResult
    {
        $order->loadMissing('beneficiary');

        return $this->create([
            'collection_currency' => $order->collection_currency->value,
            'settlement_currency' => $order->settlement_currency->value,
            'amount' => $order->isOpenAmount() ? null : $order->collectionMoney()->toDecimal(),
            'expiry_minutes' => $this->settings->defaultExpiryMinutes(),
            'creator_name' => $order->creator_name,
            'creator_email' => (string) $order->creatorEmail(),
            'creator_phone' => $order->creatorPhone(),
            'creator_email_verified_at' => $order->creator_email_verified_at?->toIso8601String(),
            'customer_note' => $order->customer_note,
            'bank_code' => $order->beneficiary->bank_code,
            'bank_name' => $order->beneficiary->bank_name,
            'account_number' => $order->beneficiary->accountNumber(),
            'terms_accepted' => true,
        ]);
    }

    public function cancel(PaymentOrder $order, string $reason = 'Cancelled by order creator.'): PaymentOrder
    {
        return DB::transaction(function () use ($order, $reason): PaymentOrder {
            /** @var PaymentOrder $locked */
            $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBeCancelled()) {
                throw ValidationException::withMessages([
                    'order' => 'This payment request can no longer be cancelled because payment has been received or the order is already closed.',
                ]);
            }

            $locked->update([
                'status' => OrderStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            $this->retireVirtualAccounts($locked, 'order_cancelled');

            $this->events->record($locked, 'order.cancelled', $reason, 'creator');

            return $locked->refresh();
        });
    }

    public function expire(PaymentOrder $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            /** @var PaymentOrder $locked */
            $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($locked === null || $locked->status !== OrderStatus::AwaitingPayment || $locked->paid_at !== null) {
                return false;
            }

            $locked->update(['status' => OrderStatus::Expired->value]);

            // Keep the same account open through the grace period so a late
            // transfer is still routed to this request for review instead of
            // being rejected or credited elsewhere. Archive retires it.
            $account = $locked->virtualAccount;

            if ($account !== null && $account->retired_at === null) {
                $account->update([
                    'expires_at' => now()->addMinutes($this->settings->expiryGraceMinutes()),
                ]);
            }

            $this->events->record($locked, 'order.expired', 'Payment request expired without a confirmed payment.');

            return true;
        });
    }

    /**
     * Keep an expired or soon-to-expire request alive.
     *
     * The same virtual account is reused and its expiry is moved forward, so
     * the payer can keep using the number they already have.
     */
    public function extend(PaymentOrder $order, int $hours): PaymentOrder
    {
        return DB::transaction(function () use ($order, $hours): PaymentOrder {
            /** @var PaymentOrder $locked */
            $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->canBeKeptAlive()) {
                throw ValidationException::withMessages([
                    'order' => 'This request can no longer be kept alive. Create a new payment request instead.',
                ]);
            }

            if (! in_array($hours, $this->settings->keepAliveOptions(), true)) {
                throw ValidationException::withMessages([
                    'hours' => 'Choose one of the available keep-alive durations.',
                ]);
            }

            if ($locked->extension_count >= $this->settings->maxExtensions()) {
                throw ValidationException::withMessages([
                    'order' => 'This request has reached the maximum number of extensions. Create a new payment request instead.',
                ]);
            }

            $base = $locked->payment_expires_at !== null && $locked->payment_expires_at->isFuture()
                ? $locked->payment_expires_at->copy()
                : now();

            $newExpiry = $base->addHours($hours);
            $cap = now()->addDays($this->settings->maxExtensionDays());

            if ($newExpiry->greaterThan($cap)) {
                $newExpiry = $cap;
            }

            if ($newExpiry->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'hours' => 'The selected duration does not extend this request.',
                ]);
            }

            $locked->update([
                'status' => OrderStatus::AwaitingPayment->value,
                'payment_expires_at' => $newExpiry,
                'expiry_reminder_sent_at' => null,
                'expiry_notice_sent_at' => null,
                'extension_count' => $locked->extension_count + 1,
                'last_extended_at' => now(),
            ]);

            $account = $locked->refresh()->virtualAccount;

            if ($account !== null) {
                $account->update(['expires_at' => $newExpiry, 'status' => 'active']);
            }

            $this->notifications->send($locked->refresh(), 'order_kept_alive', [
                'reference' => $locked->public_reference,
                'expires_at' => $newExpiry->format('j M Y, g:ia'),
                'hours' => $hours,
                'bank_name' => $account?->bank_name,
                'account_number' => $account?->accountNumber(),
                'account_name' => $account?->account_name,
            ]);

            $this->events->record($locked, 'order.extended', 'Payment request kept alive by the creator.', 'creator', null, [
                'hours' => $hours,
                'expires_at' => $newExpiry->toIso8601String(),
                'extension_count' => $locked->extension_count,
            ]);

            return $locked->refresh()->load('virtualAccount');
        });
    }

    /**
     * Archive an expired request without deleting its financial history.
     *
     * The virtual account number is retired forever. The order row, events,
     * and any recovery records stay available for audit and late payments.
     */
    public function archive(PaymentOrder $order, string $reason = 'Expired without payment after the grace period.'): bool
    {
        return DB::transaction(function () use ($order, $reason): bool {
            /** @var PaymentOrder $locked */
            $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if ($locked === null || $locked->isArchived() || $locked->paid_at !== null) {
                return false;
            }

            if ($locked->status !== OrderStatus::Expired) {
                return false;
            }

            if ($locked->collections()->exists() || $locked->hasReceivedPayment()) {
                return false;
            }

            $this->retireVirtualAccounts($locked, 'order_archived');

            $locked->update([
                'archived_at' => now(),
                'archive_reason' => $reason,
            ]);

            $this->events->record($locked, 'order.archived', $reason);

            return true;
        });
    }

    private function retireVirtualAccounts(PaymentOrder $order, string $reason): void
    {
        $order->virtualAccounts()
            ->whereIn('status', ['active', 'expired'])
            ->get()
            ->each(function (VirtualAccount $account) use ($reason): void {
                try {
                    $provider = $this->providers->driver($account->provider);

                    if ($provider->capabilities()->supports(ProviderCapability::ExpireVirtualAccount)) {
                        $provider->expireVirtualAccount($account);
                    }
                } catch (\Throwable $exception) {
                    Log::warning('Provider-side virtual account retirement failed', [
                        'virtual_account_id' => $account->id,
                        'message' => $exception->getMessage(),
                    ]);
                }

                $account->update([
                    'status' => 'retired',
                    'expired_at' => $account->expired_at ?? now(),
                    'retired_at' => now(),
                    'retirement_reason' => $reason,
                ]);
            });
    }

    public function assertWithinLimits(Money $amount): void
    {
        $limits = $this->settings->limits($amount->currency);

        if ($amount->minor < $limits['min_minor']) {
            throw ValidationException::withMessages([
                'amount' => 'The minimum amount for '.$amount->currency->value.' is '.Money::fromMinor($limits['min_minor'], $amount->currency)->format().'.',
            ]);
        }

        if ($amount->minor > $limits['max_minor']) {
            throw ValidationException::withMessages([
                'amount' => 'The maximum amount for '.$amount->currency->value.' is '.Money::fromMinor($limits['max_minor'], $amount->currency)->format().'.',
            ]);
        }
    }

    private function supportedCurrencyHint(): string
    {
        $supported = collect($this->providers->supportedCollectionCurrencies());
        $currencies = array_map(
            fn (Currency $currency): string => $currency->value,
            array_filter($this->settings->collectionCurrencies(), fn (Currency $currency): bool => $supported->contains($currency)),
        );

        return $currencies === [] ? 'No collection currencies are currently available.' : 'Currently available: '.implode(', ', $currencies).'.';
    }

    private function uniqueReference(): string
    {
        do {
            $reference = SecureToken::reference();
        } while (PaymentOrder::query()->where('public_reference', $reference)->exists());

        return $reference;
    }
}
