<?php

namespace App\Support;

use App\Enums\Currency;
use App\Models\CommissionRule;

final class CommissionBreakdown
{
    public function __construct(
        public readonly Currency $currency,
        public readonly Money $gross,
        public readonly Money $commission,
        public readonly Money $providerFee,
        public readonly Money $net,
        public readonly ?int $commissionRuleId,
        public readonly int $percentageBasisPoints,
        public readonly int $fixedAmountMinor,
        public readonly int $commissionBasisPoints,
        public readonly int $providerFeeBasisPoints,
    ) {}

    public static function empty(Currency $currency): self
    {
        $zero = Money::zero($currency);

        return new self($currency, $zero, $zero, $zero, $zero, null, 0, 0, 0, 0);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency->value,
            'gross_minor' => $this->gross->minor,
            'commission_minor' => $this->commission->minor,
            'provider_fee_minor' => $this->providerFee->minor,
            'net_minor' => $this->net->minor,
            'commission_rule_id' => $this->commissionRuleId,
            'percentage_basis_points' => $this->percentageBasisPoints,
            'fixed_amount_minor' => $this->fixedAmountMinor,
            'commission_basis_points' => $this->commissionBasisPoints,
            'provider_fee_basis_points' => $this->providerFeeBasisPoints,
            'gross' => $this->gross->toDecimal(),
            'commission' => $this->commission->toDecimal(),
            'provider_fee' => $this->providerFee->toDecimal(),
            'net' => $this->net->toDecimal(),
        ];
    }
}
