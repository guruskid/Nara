<?php

namespace App\Enums;

enum CommissionType: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';
    case PercentagePlusFixed = 'percentage_plus_fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percentage => 'Percentage',
            self::Fixed => 'Fixed amount',
            self::PercentagePlusFixed => 'Percentage + fixed',
        };
    }
}
