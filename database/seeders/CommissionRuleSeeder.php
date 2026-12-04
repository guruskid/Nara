<?php

namespace Database\Seeders;

use App\Enums\CommissionType;
use App\Models\CommissionRule;
use Illuminate\Database\Seeder;

class CommissionRuleSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            [
                'name' => 'NGN collection — 2% capped at ₦5,000',
                'collection_currency' => 'NGN',
                'settlement_currency' => 'NGN',
                'type' => CommissionType::Percentage->value,
                'percentage_basis_points' => (int) config('nara.commission.NGN.percentage_basis_points', 200),
                'fixed_amount_minor' => (int) config('nara.commission.NGN.fixed_minor', 0),
                'min_commission_minor' => (int) config('nara.commission.NGN.minimum_minor', 0),
                'max_commission_minor' => config('nara.commission.NGN.maximum_minor'),
                'provider_fee_basis_points' => (int) config('nara.commission.NGN.provider_fee_basis_points', 0),
                'priority' => 10,
            ],
            [
                'name' => 'Cross-border African collection → NGN — 1.5%',
                'collection_currency' => null,
                'settlement_currency' => 'NGN',
                'type' => CommissionType::Percentage->value,
                'percentage_basis_points' => 150,
                'fixed_amount_minor' => 0,
                'min_commission_minor' => 0,
                'max_commission_minor' => null,
                'provider_fee_basis_points' => 0,
                'priority' => 5,
            ],
            [
                'name' => 'USD → NGN collection — 1.5%',
                'collection_currency' => 'USD',
                'settlement_currency' => 'NGN',
                'type' => CommissionType::Percentage->value,
                'percentage_basis_points' => (int) config('nara.commission.USD.percentage_basis_points', 150),
                'fixed_amount_minor' => (int) config('nara.commission.USD.fixed_minor', 0),
                'min_commission_minor' => (int) config('nara.commission.USD.minimum_minor', 0),
                'max_commission_minor' => config('nara.commission.USD.maximum_minor'),
                'provider_fee_basis_points' => (int) config('nara.commission.USD.provider_fee_basis_points', 0),
                'priority' => 10,
            ],
        ];

        foreach ($rules as $rule) {
            CommissionRule::updateOrCreate(
                ['name' => $rule['name']],
                $rule + [
                    'transaction_type' => 'collection',
                    'active' => true,
                    'effective_from' => null,
                    'effective_to' => null,
                ],
            );
        }
    }
}
