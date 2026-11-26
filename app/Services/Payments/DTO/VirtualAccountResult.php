<?php

namespace App\Services\Payments\DTO;

use Carbon\CarbonInterface;

final class VirtualAccountResult
{
    /**
     * @param array<int, string> $instructions
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $accountNumber,
        public readonly string $accountName,
        public readonly string $bankName,
        public readonly ?string $bankCode,
        public readonly string $providerReference,
        public readonly ?CarbonInterface $expiresAt = null,
        public readonly array $instructions = [],
        public readonly array $raw = [],
    ) {}
}
