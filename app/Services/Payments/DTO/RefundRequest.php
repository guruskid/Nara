<?php

namespace App\Services\Payments\DTO;

use App\Support\Money;

final class RefundRequest
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $reference,
        public readonly string $idempotencyKey,
        public readonly string $providerTransactionId,
        public readonly Money $amount,
        public readonly string $reason,
        public readonly array $metadata = [],
    ) {}
}
