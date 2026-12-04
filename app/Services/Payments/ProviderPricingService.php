<?php

namespace App\Services\Payments;

use App\Support\CommissionBreakdown;
use App\Support\Money;

final class ProviderPricingService
{
    public function collectionFee(string $provider, Money $gross, ?string $method = null): ?Money
    {
        $method ??= (string) config('nara.provider_pricing.collection.'.$provider.'.default_method', 'bank_transfer');
        $schedule = config('nara.provider_pricing.collection.'.$provider.'.'.$method);

        if (! is_array($schedule)) {
            return null;
        }

        $fee = $gross->percentage((int) ($schedule['basis_points'] ?? 0));

        if (isset($schedule['fixed_minor'])) {
            $fee = $fee->add(Money::fromMinor((int) $schedule['fixed_minor'], $gross->currency));
        }

        if (isset($schedule['minimum_minor'])) {
            $fee = $fee->max(Money::fromMinor((int) $schedule['minimum_minor'], $gross->currency));
        }

        if (isset($schedule['maximum_minor'])) {
            $fee = $fee->min(Money::fromMinor((int) $schedule['maximum_minor'], $gross->currency));
        }

        return $fee;
    }

    public function applyCollectionFee(CommissionBreakdown $breakdown, Money $providerFee): CommissionBreakdown
    {
        $net = $breakdown->gross->subtract($breakdown->commission)->subtract($providerFee);

        return new CommissionBreakdown(
            currency: $breakdown->currency,
            gross: $breakdown->gross,
            commission: $breakdown->commission,
            providerFee: $providerFee,
            net: $net->isNegative() ? Money::zero($breakdown->currency) : $net,
            commissionRuleId: $breakdown->commissionRuleId,
            percentageBasisPoints: $breakdown->percentageBasisPoints,
            fixedAmountMinor: $breakdown->fixedAmountMinor,
            commissionBasisPoints: $breakdown->commissionBasisPoints,
            providerFeeBasisPoints: $breakdown->providerFeeBasisPoints,
        );
    }
}
