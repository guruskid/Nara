<?php

namespace App\Services\Payments\DTO;

use App\Support\Money;

final class RefundResult
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $status,
        public readonly string $providerReference,
        public readonly Money $amount,
        public readonly array $raw = [],
        public readonly ?string $message = null,
    ) {}

    public function isSuccessful(): bool
    {
        return in_array($this->status, ['successful', 'success', 'completed', 'processed'], true);
    }
}
