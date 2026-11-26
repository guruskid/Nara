<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;
use App\Support\Money;

final class ConversionResult
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $status,
        public readonly string $providerReference,
        public readonly Money $sourceAmount,
        public readonly Money $destinationAmount,
        public readonly string $executedRate,
        public readonly Money $fee,
        public readonly array $raw = [],
        public readonly ?string $message = null,
    ) {}

    public function isCompleted(): bool
    {
        return in_array($this->status, ['completed', 'successful', 'success', 'converted'], true);
    }

    public function isPending(): bool
    {
        return in_array($this->status, ['pending', 'processing', 'initiated'], true);
    }

    public static function pending(string $reference, Money $source, Money $destination, string $rate, Money $fee): self
    {
        return new self('pending', $reference, $source, $destination, $rate, $fee);
    }
}
