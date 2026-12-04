<?php

namespace App\Services\Conversions;

use App\Enums\Currency;
use App\Enums\ProviderCapability;
use App\Services\Payments\Exceptions\UnsupportedCapabilityException;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Payments\ProviderPricingService;
use App\Support\CommissionBreakdown;
use App\Support\CommissionEngine;
use App\Support\Money;
use App\Support\PricingEstimate;

final class PricingService
{
    public function __construct(
        private readonly CommissionEngine $commission,
        private readonly CurrencyConversionService $conversions,
        private readonly PaymentProviderManager $providers,
        private readonly ProviderPricingService $providerPricing,
    ) {}

    public function openEstimate(Currency $collectionCurrency, Currency $settlementCurrency): PricingEstimate
    {
        $rule = $this->commission->ruleFor($settlementCurrency, $collectionCurrency);
        $zero = Money::zero($settlementCurrency);
        $breakdown = $this->commission->calculate($settlementCurrency, $zero, $rule, $collectionCurrency);

        return new PricingEstimate(
            settlementCurrency: $settlementCurrency,
            gross: $zero,
            breakdown: $breakdown,
            net: $zero,
            rate: null,
            quote: null,
            rule: $rule,
        );
    }

    public function estimate(Currency $collectionCurrency, Currency $settlementCurrency, Money $amount): PricingEstimate
    {
        $rule = $this->commission->ruleFor($settlementCurrency, $collectionCurrency);

        if ($collectionCurrency === $settlementCurrency) {
            $gross = $amount;
            $breakdown = $this->commission->calculate($settlementCurrency, $gross, $rule, $collectionCurrency);

            $provider = $this->providers->forCollection($collectionCurrency);
            $providerFee = $this->providerPricing->collectionFee($provider->slug(), $gross);

            if ($providerFee !== null) {
                $breakdown = $this->providerPricing->applyCollectionFee($breakdown, $providerFee);
            }

            return new PricingEstimate(
                settlementCurrency: $settlementCurrency,
                gross: $gross,
                breakdown: $breakdown,
                net: $breakdown->net,
                rule: $rule,
            );
        }

        if ($settlementCurrency !== Currency::NGN) {
            throw new UnsupportedCapabilityException(
                'pricing',
                ProviderCapability::Conversion,
                'Only NGN settlement is currently available for cross-currency collection.',
            );
        }

        $quote = $this->conversions->requestQuote($amount, $settlementCurrency);
        $gross = $amount->convert($quote->rate, $settlementCurrency);
        $breakdown = $this->commission->calculate($settlementCurrency, $gross, $rule, $collectionCurrency);

        $providerFee = $quote->provider_fee_minor > 0
            ? Money::fromMinor($quote->provider_fee_minor, $settlementCurrency)
            : $breakdown->providerFee;

        $net = $gross->subtract($breakdown->commission)->subtract($providerFee);

        if ($net->isNegative()) {
            $net = Money::zero($settlementCurrency);
        }

        $finalBreakdown = new CommissionBreakdown(
            currency: $settlementCurrency,
            gross: $gross,
            commission: $breakdown->commission,
            providerFee: $providerFee,
            net: $net,
            commissionRuleId: $breakdown->commissionRuleId,
            percentageBasisPoints: $breakdown->percentageBasisPoints,
            fixedAmountMinor: $breakdown->fixedAmountMinor,
            commissionBasisPoints: $breakdown->commissionBasisPoints,
            providerFeeBasisPoints: $breakdown->providerFeeBasisPoints,
        );

        return new PricingEstimate(
            settlementCurrency: $settlementCurrency,
            gross: $gross,
            breakdown: $finalBreakdown,
            net: $net,
            rate: $quote->rate,
            quote: $quote,
            rule: $rule,
        );
    }
}
