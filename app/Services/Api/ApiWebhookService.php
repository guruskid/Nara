<?php

namespace App\Services\Api;

use App\Jobs\DeliverApiWebhook;
use App\Models\ApiWebhookDelivery;
use App\Models\ApiWebhookEndpoint;
use App\Models\PaymentOrder;
use Illuminate\Support\Str;

final class ApiWebhookService
{
    /**
     * Queue a signed webhook for every active endpoint subscribed to the event.
     */
    public function dispatchForOrder(PaymentOrder $order, string $type, array $extra = []): int
    {
        if ($order->api_client_id === null || ! isset(ApiWebhookEndpoint::EVENTS[$type])) {
            return 0;
        }

        $endpoints = ApiWebhookEndpoint::query()
            ->active()
            ->where('api_client_id', $order->api_client_id)
            ->get()
            ->filter(fn (ApiWebhookEndpoint $endpoint): bool => $endpoint->subscribesTo($type));

        if ($endpoints->isEmpty()) {
            return 0;
        }

        $payload = $this->payload($type, $order, $extra);
        $queued = 0;

        foreach ($endpoints as $endpoint) {
            $delivery = ApiWebhookDelivery::query()->firstOrCreate(
                [
                    'api_webhook_endpoint_id' => $endpoint->id,
                    'event_id' => (string) $payload['id'],
                ],
                [
                    'api_client_id' => $order->api_client_id,
                    'payment_order_id' => $order->id,
                    'event_type' => $type,
                    'payload' => $payload,
                    'status' => 'pending',
                    'next_attempt_at' => now(),
                ],
            );

            if ($delivery->wasRecentlyCreated) {
                DeliverApiWebhook::dispatch($delivery->id)->onQueue('webhooks');
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * Queue a synthetic ping delivery so developers can verify their endpoint.
     */
    public function sendTest(ApiWebhookEndpoint $endpoint): ApiWebhookDelivery
    {
        $delivery = ApiWebhookDelivery::query()->create([
            'api_webhook_endpoint_id' => $endpoint->id,
            'api_client_id' => $endpoint->api_client_id,
            'payment_order_id' => null,
            'event_id' => 'evt_'.Str::ulid(),
            'event_type' => 'ping',
            'payload' => [
                'id' => 'evt_'.Str::ulid(),
                'type' => 'ping',
                'api_version' => 'v1',
                'created_at' => now()->toIso8601String(),
                'data' => [
                    'message' => 'This is a test delivery from NARA.',
                    'endpoint_id' => $endpoint->id,
                ],
            ],
            'status' => 'pending',
            'next_attempt_at' => now(),
        ]);

        DeliverApiWebhook::dispatch($delivery->id)->onQueue('webhooks');

        return $delivery;
    }

    public function replay(ApiWebhookDelivery $delivery): void
    {
        $delivery->update([
            'status' => 'pending',
            'attempts' => 0,
            'response_code' => null,
            'response_body' => null,
            'error' => null,
            'delivered_at' => null,
            'next_attempt_at' => now(),
        ]);

        DeliverApiWebhook::dispatch($delivery->id)->onQueue('webhooks');
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(string $type, ?PaymentOrder $order, array $extra = []): array
    {
        return [
            'id' => 'evt_'.Str::ulid(),
            'type' => $type,
            'api_version' => 'v1',
            'created_at' => now()->toIso8601String(),
            'data' => $order === null
                ? $extra
                : array_merge($this->orderData($order), $extra),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function orderData(PaymentOrder $order): array
    {
        return [
            'reference' => $order->public_reference,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'collection_currency' => $order->collection_currency->value,
            'settlement_currency' => $order->settlement_currency->value,
            'is_open_amount' => $order->isOpenAmount(),
            'requested_amount' => $order->isOpenAmount() ? null : $order->collectionMoney()->toDecimal(),
            'collected_amount' => $order->paid_at ? $order->collectionMoney()->toDecimal() : null,
            'commission' => $order->commissionMoney()->toDecimal(),
            'payout_estimate' => $order->netSettlementMoney()?->toDecimal(),
            'exchange_rate' => $order->exchange_rate,
            'expires_at' => $order->payment_expires_at->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'settled_at' => $order->settled_at?->toIso8601String(),
            'requires_review' => $order->requires_review,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /**
     * Reject localhost, private ranges and link-local addresses to reduce SSRF risk.
     */
    public function isDeliverableUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        if ($scheme !== 'https' && ! app()->environment(['local', 'testing'])) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower((string) $parts['host']);

        if (app()->environment('testing')) {
            return true;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return app()->environment(['local']);
        }

        $addresses = gethostbynamel($host) ?: [];

        if ($addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            $public = filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            );

            if ($public === false) {
                return app()->environment(['local', 'testing']);
            }
        }

        return true;
    }
}
