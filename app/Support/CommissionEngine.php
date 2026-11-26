<?php

namespace App\Support;

use App\Enums\CommissionType;
use App\Enums\Currency;
use App\Models\CommissionRule;

final class CommissionEngine
{
    public function calculate(
        Currency $settlementCurrency,
        Money $gross,
        ?CommissionRule $rule = null,
        ?Currency $collectionCurrency = null,
    ): CommissionBreakdown {
        $rule ??= CommissionRule::activeFor($settlementCurrency, $collectionCurrency);
        $rule ??= $this->configRule($settlementCurrency, $collectionCurrency);

        if ($rule === null) {
            return new CommissionBreakdown(
                currency: $settlementCurrency,
                gross: $gross,
                commission: Money::zero($settlementCurrency),
                providerFee: Money::zero($settlementCurrency),
                net: $gross,
                commissionRuleId: null,
                percentageBasisPoints: 0,
                fixedAmountMinor: 0,
                commissionBasisPoints: 0,
                providerFeeBasisPoints: 0,
            );
        }

        return $rule->calculate($gross);
    }

    public function ruleFor(
        Currency $settlementCurrency,
        ?Currency $collectionCurrency = null,
    ): ?CommissionRule {
        return CommissionRule::activeFor($settlementCurrency, $collectionCurrency)
            ?? $this->configRule($settlementCurrency, $collectionCurrency);
    }

    private function configRule(Currency $settlement, ?Currency $collection): ?CommissionRule
    {
        $config = config('nara.commission.'.$settlement->value);

        if (! is_array($config)) {
            return null;
        }

        return new CommissionRule([
            'name' => 'Default '.$settlement->value.' commission',
            'collection_currency' => $collection?->value,
            'settlement_currency' => $settlement->value,
            'transaction_type' => 'collection',
            'type' => CommissionType::PercentagePlusFixed->value,
            'percentage_basis_points' => (int) ($config['percentage_basis_points'] ?? 0),
            'fixed_amount_minor' => (int) ($config['fixed_minor'] ?? 0),
            'min_commission_minor' => (int) ($config['minimum_minor'] ?? 0),
            'max_commission_minor' => $config['maximum_minor'] !== null ? (int) $config['maximum_minor'] : null,
            'provider_fee_basis_points' => (int) ($config['provider_fee_basis_points'] ?? 0),
            'active' => true,
        ]);
    }
}
