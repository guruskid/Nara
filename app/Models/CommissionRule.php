<?php

namespace App\Models;

use App\Enums\CommissionType;
use App\Enums\Currency;
use App\Support\CommissionBreakdown;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class CommissionRule extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'collection_currency' => Currency::class,
            'settlement_currency' => Currency::class,
            'type' => CommissionType::class,
            'percentage_basis_points' => 'integer',
            'fixed_amount_minor' => 'integer',
            'min_commission_minor' => 'integer',
            'max_commission_minor' => 'integer',
            'provider_fee_basis_points' => 'integer',
            'priority' => 'integer',
            'active' => 'boolean',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }

    public static function activeFor(Currency $settlementCurrency, ?Currency $collectionCurrency = null): ?self
    {
        $now = Carbon::now();

        return static::query()
            ->where('active', true)
            ->where('transaction_type', 'collection')
            ->where('settlement_currency', $settlementCurrency->value)
            ->where(function (Builder $query) use ($collectionCurrency): void {
                $query->whereNull('collection_currency');

                if ($collectionCurrency !== null) {
                    $query->orWhere('collection_currency', $collectionCurrency->value);
                }
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('effective_from')->orWhere('effective_from', '<=', $now);
            })
            ->where(function (Builder $query) use ($now): void {
                $query->whereNull('effective_to')->orWhere('effective_to', '>=', $now);
            })
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->first();
    }

    public function calculate(Money $gross): CommissionBreakdown
    {
        $percentageBasisPoints = (int) ($this->percentage_basis_points ?? 0);
        $fixedAmountMinor = (int) ($this->fixed_amount_minor ?? 0);
        $providerFeeBasisPoints = (int) ($this->provider_fee_basis_points ?? 0);
        $type = $this->type ?? CommissionType::Percentage;

        $percentage = $type === CommissionType::Percentage || $type === CommissionType::PercentagePlusFixed
            ? $gross->percentage($percentageBasisPoints)
            : Money::zero($gross->currency);

        $fixed = $type === CommissionType::Fixed || $type === CommissionType::PercentagePlusFixed
            ? Money::fromMinor($fixedAmountMinor, $gross->currency)
            : Money::zero($gross->currency);

        $commission = $percentage->add($fixed);

        $minimum = Money::fromMinor((int) ($this->min_commission_minor ?? 0), $gross->currency);

        if ($commission->compareTo($minimum) < 0) {
            $commission = $minimum;
        }

        if ($this->max_commission_minor !== null) {
            $maximum = Money::fromMinor($this->max_commission_minor, $gross->currency);

            if ($commission->compareTo($maximum) > 0) {
                $commission = $maximum;
            }
        }

        if ($commission->compareTo($gross) > 0) {
            $commission = $gross;
        }

        $providerFee = $gross->percentage($providerFeeBasisPoints);
        $net = $gross->subtract($commission)->subtract($providerFee);

        if ($net->isNegative()) {
            $net = Money::zero($gross->currency);
        }

        return new CommissionBreakdown(
            currency: $gross->currency,
            gross: $gross,
            commission: $commission,
            providerFee: $providerFee,
            net: $net,
            commissionRuleId: $this->id,
            percentageBasisPoints: $percentageBasisPoints,
            fixedAmountMinor: $fixedAmountMinor,
            commissionBasisPoints: $percentageBasisPoints,
            providerFeeBasisPoints: $providerFeeBasisPoints,
        );
    }
}
