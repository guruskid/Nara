<?php

namespace App\Support;

use App\Enums\Currency;
use App\Models\CommissionRule;
use App\Models\CurrencyQuote;

final class PricingEstimate
{
    public function __construct(
        public readonly Currency $settlementCurrency,
        public readonly Money $gross,
        public readonly CommissionBreakdown $breakdown,
        public readonly Money $net,
        public readonly ?string $rate = null,
        public readonly ?CurrencyQuote $quote = null,
        public readonly ?CommissionRule $rule = null,
    ) {}

    public function providerFee(): Money
    {
        return $this->breakdown->providerFee;
    }

    public function commission(): Money
    {
        return $this->breakdown->commission;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'settlement_currency' => $this->settlementCurrency->value,
            'gross_minor' => $this->gross->minor,
            'gross' => $this->gross->toDecimal(),
            'commission_minor' => $this->commission()->minor,
            'commission' => $this->commission()->toDecimal(),
            'provider_fee_minor' => $this->providerFee()->minor,
            'provider_fee' => $this->providerFee()->toDecimal(),
            'net_minor' => $this->net->minor,
            'net' => $this->net->toDecimal(),
            'rate' => $this->rate,
            'quote_reference' => $this->quote?->provider_reference,
            'quote_expires_at' => $this->quote?->expires_at?->toIso8601String(),
            'commission_rule_id' => $this->breakdown->commissionRuleId,
            'percentage_basis_points' => $this->breakdown->percentageBasisPoints,
            'fixed_amount_minor' => $this->breakdown->fixedAmountMinor,
            'provider_fee_basis_points' => $this->breakdown->providerFeeBasisPoints,
            'rule' => $this->rule?->only([
                'name', 'type', 'percentage_basis_points', 'fixed_amount_minor',
                'min_commission_minor', 'max_commission_minor', 'provider_fee_basis_points',
            ]),
        ];
    }
}
