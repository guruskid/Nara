<?php

namespace App\Services\Compliance\DTO;

final class KycVerificationResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $providerReference = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}

    public function isVerified(): bool
    {
        return in_array($this->status, ['verified', 'approved', 'clear'], true);
    }

    public function isRejected(): bool
    {
        return in_array($this->status, ['rejected', 'declined', 'failed'], true);
    }
}
