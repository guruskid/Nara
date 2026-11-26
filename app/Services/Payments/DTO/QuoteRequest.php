<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;
use App\Support\Money;
use Carbon\CarbonInterface;

final class QuoteRequest
{
    public function __construct(
        public readonly Currency $sourceCurrency,
        public readonly Currency $destinationCurrency,
        public readonly Money $amount,
        public readonly string $transactionType = 'conversion',
        public readonly string $action = 'send',
        public readonly ?string $paymentDestination = null,
        public readonly ?string $paymentMethod = null,
    ) {}
}
