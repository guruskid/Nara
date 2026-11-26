<?php

namespace App\Services\Payments\DTO;

use App\Enums\PayoutStatus;
use App\Enums\Currency;
use App\Support\Money;

final class PayoutResult
{
    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly PayoutStatus $status,
        public readonly string $providerReference,
        public readonly Money $amount,
        public readonly ?string $message = null,
        public readonly ?string $providerFee = null,
        public readonly array $raw = [],
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status === PayoutStatus::Successful;
    }

    public function isUnknown(): bool
    {
        return in_array($this->status, [PayoutStatus::Pending, PayoutStatus::Unknown, PayoutStatus::Processing, PayoutStatus::Initiated], true);
    }

    public static function unknown(string $reference, Money $amount, ?string $message = null): self
    {
        return new self(PayoutStatus::Unknown, $reference, $amount, $message);
    }
}
