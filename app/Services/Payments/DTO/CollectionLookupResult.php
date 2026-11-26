<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;

final class CollectionLookupResult
{
    public const STATUS_SUCCESSFUL = 'successful';

    public const STATUS_PENDING = 'pending';

    public const STATUS_FAILED = 'failed';

    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $status,
        public readonly string $currency,
        public readonly int $amountMinor,
        public readonly ?string $transactionId,
        public readonly ?string $reference,
        public readonly ?string $paidAt = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESSFUL;
    }
}
