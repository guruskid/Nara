<?php

namespace App\Services\Payments\DTO;

final class BankVerificationResult
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly bool $verified,
        public readonly ?string $accountName,
        public readonly ?string $providerReference = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}
}
