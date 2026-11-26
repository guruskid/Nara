<?php

namespace App\Enums;

enum ProviderCapability: string
{
    case NgnVirtualAccount = 'ngn_virtual_account';
    case UsdVirtualAccount = 'usd_virtual_account';
    case BankVerification = 'bank_verification';
    case Payout = 'payout';
    case Conversion = 'conversion';
    case Refund = 'refund';
    case ExpireVirtualAccount = 'expire_virtual_account';
    case ExactAmount = 'exact_amount';
    case OpenAmount = 'open_amount';
    case CustomExpiry = 'custom_expiry';

    public function label(): string
    {
        return match ($this) {
            self::NgnVirtualAccount => 'NGN virtual accounts',
            self::UsdVirtualAccount => 'USD virtual accounts',
            self::BankVerification => 'Bank verification',
            self::Payout => 'Payouts',
            self::Conversion => 'Currency conversion',
            self::Refund => 'Refunds',
            self::ExpireVirtualAccount => 'Virtual account expiry',
            self::ExactAmount => 'Exact amount enforcement',
            self::OpenAmount => 'Open amount collection',
            self::CustomExpiry => 'Custom account expiry',
        };
    }
}
