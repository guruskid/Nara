<?php

namespace App\Services\Conversions;

use App\Enums\Currency;
use App\Services\Payments\DTO\QuoteRequest;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Payments\ProviderPricingService;
use App\Services\SettingService;
use App\Support\CommissionEngine;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

final class PricingPreviewService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
        private readonly ProviderPricingService $providerPricing,
        private readonly CommissionEngine $commission,
        private readonly SettingService $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function calculate(Currency $collectionCurrency, Money $amount): array
    {
        if (! $this->settings->isCurrencyEnabled($collectionCurrency) || ! $this->providers->supportsCollection($collectionCurrency)) {
            throw ValidationException::withMessages(['currency' => 'This currency is not currently available for collection.']);
        }

        $limits = $this->settings->limits($collectionCurrency);

        if ($amount->minor < $limits['min_minor']) {
            throw ValidationException::withMessages([
                'amount' => 'The minimum is '.Money::fromMinor($limits['min_minor'], $collectionCurrency)->format().'.',
            ]);
        }

        if ($amount->minor > $limits['max_minor']) {
            throw ValidationException::withMessages([
                'amount' => 'The maximum is '.Money::fromMinor($limits['max_minor'], $collectionCurrency)->format().'.',
            ]);
        }

        $settlementCurrency = Currency::NGN;
        $rule = $this->commission->ruleFor($settlementCurrency, $collectionCurrency);
        $rate = null;
        $quote = null;

        if ($collectionCurrency === Currency::NGN) {
            $gross = $amount;
            $breakdown = $this->commission->calculate($settlementCurrency, $gross, $rule, $collectionCurrency);
            $provider = $this->providers->forCollection($collectionCurrency);
            $providerFee = $this->providerPricing->collectionFee($provider->slug(), $gross) ?? $breakdown->providerFee;
        } else {
            $provider = $this->providers->forConversion();
            $quote = $provider->getQuote(new QuoteRequest(
                sourceCurrency: $collectionCurrency,
                destinationCurrency: $settlementCurrency,
                amount: $amount,
                transactionType: 'conversion',
                action: 'send',
            ));

            $rate = $quote->rate;
            $gross = $amount->convert($rate, $settlementCurrency);
            $breakdown = $this->commission->calculate($settlementCurrency, $gross, $rule, $collectionCurrency);
            $providerFee = $quote->fee->isPositive() ? $quote->fee : $breakdown->providerFee;
        }

        $net = $gross->subtract($breakdown->commission)->subtract($providerFee);

        if ($net->isNegative()) {
            $net = Money::zero($settlementCurrency);
        }

        return [
            'collection_currency' => $collectionCurrency->value,
            'settlement_currency' => $settlementCurrency->value,
            'amount' => $amount->toDecimal(),
            'amount_formatted' => $amount->format(),
            'rate' => $rate,
            'rate_label' => $rate ? '₦'.number_format((float) $rate, 2).' / '.$collectionCurrency->value.' 1' : null,
            'gross' => $gross->toDecimal(),
            'gross_formatted' => $gross->format(),
            'commission' => $breakdown->commission->toDecimal(),
            'commission_formatted' => $breakdown->commission->format(),
            'provider_fee' => $providerFee->toDecimal(),
            'provider_fee_formatted' => $providerFee->format(),
            'net' => $net->toDecimal(),
            'net_formatted' => $net->format(),
            'rate_expires_at' => $quote?->expiresAt?->toIso8601String(),
            'provider' => $collectionCurrency === Currency::NGN ? $this->providers->forCollection($collectionCurrency)->slug() : $provider->slug(),
            'sandbox' => $collectionCurrency === Currency::NGN
                ? $this->providers->forCollection($collectionCurrency)->isSandbox()
                : $provider->isSandbox(),
            'quoted_at' => now()->toIso8601String(),
        ];
    }
}
