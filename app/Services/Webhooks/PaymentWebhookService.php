<?php

namespace App\Services\Webhooks;

use App\Enums\WebhookStatus;
use App\Jobs\ProcessWebhookEvent;
use App\Models\VirtualAccount;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentProviderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class PaymentWebhookService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
    ) {}

    /**
     * @return array{accepted: bool, message: string, event_id: ?int}
     */
    public function ingest(string $providerSlug, Request $request): array
    {
        try {
            $provider = $this->providers->driver($providerSlug);
            $verification = $provider->verifyWebhook($request);
        } catch (\Throwable $exception) {
            Log::warning('Webhook provider is unavailable or unverified', [
                'provider' => $providerSlug,
                'message' => $exception->getMessage(),
                'ip' => $request->ip(),
            ]);

            return ['accepted' => false, 'message' => 'Webhook provider is unavailable.', 'event_id' => null];
        }

        if (! $verification->valid) {
            $event = WebhookEvent::firstOrCreate(
                ['idempotency_key' => 'invalid:'.$verification->idempotencyKey.':'.substr(hash('sha256', $request->getContent()), 0, 16)],
                [
                    'provider' => $providerSlug,
                    'event_id' => $verification->eventId,
                    'event_type' => $verification->eventType,
                    'status' => WebhookStatus::InvalidSignature->value,
                    'signature_valid' => false,
                    'headers' => $verification->headers,
                    'payload' => $this->sanitisePayload($verification->payload),
                    'failure_reason' => $verification->message,
                ]
            );

            Log::warning('Rejected payment webhook with invalid signature', [
                'provider' => $providerSlug,
                'event_id' => $event->id,
                'ip' => $request->ip(),
            ]);

            return ['accepted' => false, 'message' => 'Invalid webhook signature.', 'event_id' => $event->id];
        }

        $sanitised = $this->sanitisePayload($verification->payload);
        $fingerprint = $this->receivingAccountFingerprint($providerSlug, $verification->payload);

        if ($fingerprint !== null) {
            $sanitised['receiving_account_fingerprint'] = $fingerprint;
        }

        $event = WebhookEvent::firstOrCreate(
            ['idempotency_key' => $verification->idempotencyKey],
            [
                'provider' => $providerSlug,
                'event_id' => $verification->eventId,
                'event_type' => $verification->eventType,
                'status' => WebhookStatus::Received->value,
                'signature_valid' => true,
                'headers' => $verification->headers,
                'payload' => $sanitised,
            ],
        );

        if ($event->wasRecentlyCreated) {
            ProcessWebhookEvent::dispatch($event->id)->onQueue('webhooks');
        }

        return [
            'accepted' => true,
            'message' => $event->wasRecentlyCreated ? 'Webhook accepted.' : 'Webhook already received.',
            'event_id' => $event->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    /**
     * Compute a non-sensitive fingerprint for the receiving account, if the
     * webhook payload includes the account number and currency. The fingerprint
     * survives payload sanitisation so late/misrouted payments can be resolved.
     */
    private function receivingAccountFingerprint(string $provider, array $payload): ?string
    {
        $accountNumber = trim((string) (
            $payload['account_number']
            ?? $payload['accountNumber']
            ?? $payload['destination_account']
            ?? $payload['destinationAccount']
            ?? ''
        ));

        $currency = $payload['currency'] ?? null;

        if ($accountNumber === '' || ! is_string($currency) || $currency === '') {
            return null;
        }

        return VirtualAccount::fingerprintFor($provider, $currency, $accountNumber);
    }

    private function sanitisePayload(array $payload): array
    {
        $sensitive = ['accountnumber', 'account_number', 'bvn', 'nin', 'cardnumber', 'card_number', 'cvv', 'pin'];

        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->sanitisePayload($value);

                continue;
            }

            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $payload[$key] = '***';
            }
        }

        return $payload;
    }

    /**
     * Explicit local/test-only ingestion path used by the sandbox simulator.
     *
     * @param  array<string, mixed>  $payload
     */
    public function ingestSandbox(array $payload): WebhookEvent
    {
        if (app()->environment('production')) {
            throw new \RuntimeException('Sandbox simulation is disabled in production.');
        }

        $sanitised = $payload;
        $fingerprint = $this->receivingAccountFingerprint('sandbox', $payload);

        if ($fingerprint !== null) {
            $sanitised['receiving_account_fingerprint'] = $fingerprint;
        }

        $event = WebhookEvent::firstOrCreate(
            ['idempotency_key' => 'sandbox:'.($payload['event_id'] ?? hash('sha256', json_encode($payload)))],
            [
                'provider' => 'sandbox',
                'event_id' => $payload['event_id'] ?? null,
                'event_type' => $payload['type'] ?? null,
                'status' => WebhookStatus::Received->value,
                'signature_valid' => true,
                'headers' => ['x-nara-sandbox-signature' => 'simulated'],
                'payload' => $sanitised,
            ],
        );

        if ($event->wasRecentlyCreated) {
            ProcessWebhookEvent::dispatch($event->id)->onQueue('webhooks');
        }

        return $event;
    }
}
