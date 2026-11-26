<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;
use App\Support\Money;
use Carbon\CarbonInterface;

final class VirtualAccountRequest
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $orderReference,
        public readonly Currency $currency,
        public readonly ?Money $expectedAmount,
        public readonly string $customerName,
        public readonly ?string $customerEmail,
        public readonly ?string $customerPhone,
        public readonly ?CarbonInterface $expiresAt = null,
        public readonly ?string $narration = null,
        public readonly array $metadata = [],
    ) {}
}
