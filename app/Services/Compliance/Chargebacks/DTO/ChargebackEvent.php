<?php

namespace App\Services\Compliance\Chargebacks\DTO;

use App\Enums\Currency;

final class ChargebackEvent
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $eventId,
        public readonly string $eventType,
        public readonly ?string $orderReference,
        public readonly ?string $providerReference,
        public readonly ?Currency $currency,
        public readonly ?int $amountMinor,
        public readonly ?string $reason,
        public readonly ?string $dueAt,
        public readonly array $raw = [],
    ) {}

    public function idempotencyKey(): string
    {
        return $this->provider.':'.$this->eventId;
    }
}
