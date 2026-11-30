<?php

namespace App\Services\Compliance\Chargebacks\Providers;

use App\Enums\Currency;
use App\Services\Compliance\Chargebacks\Contracts\ChargebackProviderInterface;
use App\Services\Compliance\Chargebacks\DTO\ChargebackEvent;
use Illuminate\Http\Request;

class GenericChargebackProvider implements ChargebackProviderInterface
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        private readonly string $slug,
        private readonly array $config,
    ) {}

    public function slug(): string
    {
        return $this->slug;
    }

    public function isConfigured(): bool
    {
        return filled($this->config['secret'] ?? null);
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = (string) ($this->config['secret'] ?? '');
        $header = (string) ($this->config['signature_header'] ?? 'X-Chargeback-Signature');
        $algorithm = (string) ($this->config['signature_algorithm'] ?? 'sha256');
        $signature = (string) $request->header($header, '');

        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac($algorithm, $request->getContent(), $secret), $signature);
    }

    public function parseWebhook(array $payload, string $rawBody): ChargebackEvent
    {
        $eventId = (string) ($payload['event_id'] ?? $payload['id'] ?? hash('sha256', $rawBody));
        $currency = isset($payload['currency']) ? Currency::tryFrom(strtoupper((string) $payload['currency'])) : null;

        return new ChargebackEvent(
            provider: $this->slug,
            eventId: $eventId,
            eventType: strtolower((string) ($payload['event'] ?? $payload['type'] ?? $payload['status'] ?? 'unknown')),
            orderReference: isset($payload['order_reference']) ? (string) $payload['order_reference'] : null,
            providerReference: isset($payload['provider_reference']) ? (string) $payload['provider_reference'] : null,
            currency: $currency,
            amountMinor: isset($payload['amount_minor']) ? (int) $payload['amount_minor'] : null,
            reason: isset($payload['reason']) ? (string) $payload['reason'] : null,
            dueAt: isset($payload['due_at']) ? (string) $payload['due_at'] : null,
            raw: $payload,
        );
    }
}
