<?php

namespace App\Services\Settlements;

use App\Enums\CommissionType;
use App\Enums\Currency;
use App\Models\Commission;
use App\Models\CommissionRule;
use App\Models\PaymentOrder;
use App\Services\Payments\ProviderPricingService;
use App\Support\CommissionBreakdown;
use App\Support\CommissionEngine;
use App\Support\Money;

final class CommissionService
{
    public function __construct(
        private readonly CommissionEngine $engine,
        private readonly LedgerService $ledger,
        private readonly ProviderPricingService $providerPricing,
    ) {}

    public function calculateForOrder(PaymentOrder $order, Money $gross, ?Money $providerFee = null): CommissionBreakdown
    {
        $snapshot = $order->commission_snapshot['rule'] ?? null;
        $rule = null;

        if (is_array($snapshot)) {
            $rule = new CommissionRule([
                'name' => $snapshot['name'] ?? 'Order commission',
                'collection_currency' => $order->collection_currency->value,
                'settlement_currency' => $order->settlement_currency->value,
                'transaction_type' => 'collection',
                'type' => $snapshot['type'] ?? CommissionType::Percentage->value,
                'percentage_basis_points' => (int) ($snapshot['percentage_basis_points'] ?? 0),
                'fixed_amount_minor' => (int) ($snapshot['fixed_amount_minor'] ?? 0),
                'min_commission_minor' => (int) ($snapshot['min_commission_minor'] ?? 0),
                'max_commission_minor' => isset($snapshot['max_commission_minor']) ? (int) $snapshot['max_commission_minor'] : null,
                'provider_fee_basis_points' => (int) ($snapshot['provider_fee_basis_points'] ?? 0),
                'active' => true,
            ]);
        }

        $breakdown = $this->engine->calculate(
            $order->settlement_currency,
            $gross,
            $rule,
            $order->collection_currency,
        );

        if ($providerFee === null && $gross->currency === Currency::NGN) {
            $providerFee = $this->providerPricing->collectionFee($order->payment_provider, $gross);
        }

        if ($providerFee === null) {
            return $breakdown;
        }

        $net = $gross->subtract($breakdown->commission)->subtract($providerFee);

        if ($net->isNegative()) {
            $net = Money::zero($gross->currency);
        }

        return new CommissionBreakdown(
            currency: $gross->currency,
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
    }

    public function record(PaymentOrder $order, CommissionBreakdown $breakdown): Commission
    {
        $commission = Commission::updateOrCreate(
            ['payment_order_id' => $order->id],
            [
                'commission_rule_id' => $breakdown->commissionRuleId,
                'currency' => $breakdown->currency->value,
                'gross_minor' => $breakdown->gross->minor,
                'percentage_basis_points' => $breakdown->percentageBasisPoints,
                'fixed_amount_minor' => $breakdown->fixedAmountMinor,
                'commission_minor' => $breakdown->commission->minor,
                'provider_fee_minor' => $breakdown->providerFee->minor,
                'net_minor' => $breakdown->net->minor,
                'snapshot' => $breakdown->toArray(),
                'created_at' => $order->commission?->created_at ?? now(),
            ],
        );

        if ($breakdown->commission->isPositive()) {
            $this->ledger->commissionRecognized($order, $breakdown->commission, $breakdown->commissionRuleId);
        }

        if ($breakdown->providerFee->isPositive()) {
            $this->ledger->providerFeeRecognized($order, $breakdown->providerFee, $order->provider_reference ?: 'provider');
        }

        return $commission;
    }

    public function settlementCurrency(): Currency
    {
        return Currency::NGN;
    }
}
