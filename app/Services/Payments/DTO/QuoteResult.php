<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;
use App\Support\Money;
use Carbon\CarbonInterface;

final class QuoteResult
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $rate,
        public readonly Money $destinationAmount,
        public readonly Money $fee,
        public readonly string $providerReference,
        public readonly ?CarbonInterface $expiresAt = null,
        public readonly array $raw = [],
        public readonly string $status = 'active',
    ) {}

    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt->isPast();
    }
}
