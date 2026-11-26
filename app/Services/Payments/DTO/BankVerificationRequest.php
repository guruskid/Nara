<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;

final class BankVerificationRequest
{
    public function __construct(
        public readonly string $bankCode,
        public readonly string $bankName,
        public readonly string $accountNumber,
        public readonly Currency $currency = Currency::NGN,
        public readonly string $country = 'NG',
    ) {}
}
