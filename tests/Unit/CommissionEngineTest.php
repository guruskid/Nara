<?php

namespace Tests\Unit;

use App\Enums\CommissionType;
use App\Enums\Currency;
use App\Models\CommissionRule;
use App\Support\CommissionEngine;
use App\Support\Money;
use Tests\TestCase;

class CommissionEngineTest extends TestCase
{
    public function test_percentage_commission_is_calculated_in_minor_units(): void
    {
        $rule = new CommissionRule([
            'type' => CommissionType::Percentage->value,
            'percentage_basis_points' => 100,
            'provider_fee_basis_points' => 0,
            'min_commission_minor' => 0,
            'active' => true,
        ]);

        $breakdown = (new CommissionEngine)->calculate(Currency::NGN, Money::fromMinor(10_000_000, Currency::NGN), $rule);

        $this->assertSame(100_000, $breakdown->commission->minor);
        $this->assertSame(9_900_000, $breakdown->net->minor);
    }

    public function test_percentage_plus_fixed_commission_respects_minimum_and_maximum(): void
    {
        $rule = new CommissionRule([
            'type' => CommissionType::PercentagePlusFixed->value,
            'percentage_basis_points' => 150,
            'fixed_amount_minor' => 50_000,
            'min_commission_minor' => 1_000_000,
            'max_commission_minor' => 5_000_000,
            'provider_fee_basis_points' => 50,
            'active' => true,
        ]);

        $small = (new CommissionEngine)->calculate(Currency::NGN, Money::fromMinor(10_000_000, Currency::NGN), $rule);
        $this->assertSame(1_000_000, $small->commission->minor);
        $this->assertSame(8_950_000, $small->net->minor);

        $large = (new CommissionEngine)->calculate(Currency::NGN, Money::fromMinor(1_000_000_000, Currency::NGN), $rule);
        $this->assertSame(5_000_000, $large->commission->minor);
        $this->assertSame(5_000_000, $large->providerFee->minor);
        $this->assertSame(990_000_000, $large->net->minor);
    }

    public function test_commission_never_exceeds_gross(): void
    {
        $rule = new CommissionRule([
            'type' => CommissionType::Fixed->value,
            'fixed_amount_minor' => 500_000,
            'min_commission_minor' => 0,
            'provider_fee_basis_points' => 0,
            'active' => true,
        ]);

        $breakdown = (new CommissionEngine)->calculate(Currency::NGN, Money::fromMinor(100_000, Currency::NGN), $rule);

        $this->assertSame(100_000, $breakdown->commission->minor);
        $this->assertSame(0, $breakdown->net->minor);
    }
}
