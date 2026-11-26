<?php

namespace App\Enums;

enum LedgerEntryType: string
{
    case Collection = 'collection';
    case Commission = 'commission';
    case ProviderFee = 'provider_fee';
    case Conversion = 'conversion';
    case Payout = 'payout';
    case Refund = 'refund';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Collection => 'Collection',
            self::Commission => 'Commission',
            self::ProviderFee => 'Provider fee',
            self::Conversion => 'Currency conversion',
            self::Payout => 'Beneficiary payout',
            self::Refund => 'Refund',
            self::Adjustment => 'Manual adjustment',
            self::Reversal => 'Reversal',
        };
    }
}
