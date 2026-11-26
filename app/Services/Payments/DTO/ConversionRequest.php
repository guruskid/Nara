<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;
use App\Support\Money;

final class ConversionRequest
{
    public function __construct(
        public readonly string $quoteReference,
        public readonly Currency $sourceCurrency,
        public readonly Currency $destinationCurrency,
        public readonly Money $amount,
        public readonly string $idempotencyKey,
    ) {}
}
