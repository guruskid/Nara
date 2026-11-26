<?php

namespace App\Services\Payments\DTO;

final class WebhookVerificationResult
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly bool $valid,
        public readonly string $provider,
        public readonly string $idempotencyKey,
        public readonly array $payload,
        public readonly array $headers = [],
        public readonly ?string $eventId = null,
        public readonly ?string $eventType = null,
        public readonly ?string $message = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payloadSummary(): array
    {
        return [
            'event_id' => $this->eventId,
            'event_type' => $this->eventType,
            'idempotency_key' => $this->idempotencyKey,
        ];
    }
}
