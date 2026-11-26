<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;
use App\Support\Money;

final class PayoutRequest
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $reference,
        public readonly string $idempotencyKey,
        public readonly Money $amount,
        public readonly string $accountName,
        public readonly string $accountNumber,
        public readonly string $bankCode,
        public readonly string $bankName,
        public readonly string $narration,
        public readonly Currency $currency = Currency::NGN,
        public readonly string $country = 'NG',
        public readonly array $metadata = [],
    ) {}
}
