<?php

namespace App\Jobs;

use App\Models\ApiWebhookDelivery;
use App\Services\Admin\AdminAlertService;
use App\Services\Api\ApiWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class DeliverApiWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 6;

    public int $timeout = 20;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900, 1800, 3600];

    public function __construct(public readonly int $deliveryId) {}

    public function handle(ApiWebhookService $webhooks): void
    {
        $delivery = ApiWebhookDelivery::query()->with('endpoint')->find($this->deliveryId);

        if ($delivery === null || $delivery->isDelivered()) {
            return;
        }

        $endpoint = $delivery->endpoint;

        if ($endpoint === null || ! $endpoint->active) {
            $delivery->update([
                'status' => 'failed',
                'error' => 'The webhook endpoint is inactive or was deleted.',
            ]);

            return;
        }

        if (! $webhooks->isDeliverableUrl($endpoint->url)) {
            $delivery->update([
                'status' => 'failed',
                'error' => 'The webhook URL is not allowed. Use a public HTTPS URL.',
            ]);

            return;
        }

        $body = json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $endpoint->secret());

        $delivery->forceFill([
            'attempts' => $delivery->attempts + 1,
            'status' => 'delivering',
            'next_attempt_at' => null,
        ])->save();

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'User-Agent' => 'NARA-Webhooks/1.0',
                'X-NARA-Event' => $delivery->event_type,
                'X-NARA-Delivery' => (string) $delivery->event_id,
                'X-NARA-Timestamp' => (string) $timestamp,
                'X-NARA-Signature' => 'sha256='.$signature,
            ])->timeout(10)->withBody($body, 'application/json')->post($endpoint->url);

            if ($response->successful()) {
                $delivery->update([
                    'status' => 'delivered',
                    'response_code' => $response->status(),
                    'response_body' => mb_substr($response->body(), 0, 2000),
                    'error' => null,
                    'delivered_at' => now(),
                ]);

                $endpoint->update([
                    'failure_count' => 0,
                    'last_success_at' => now(),
                ]);

                return;
            }

            $delivery->update([
                'response_code' => $response->status(),
                'response_body' => mb_substr($response->body(), 0, 2000),
                'error' => 'Endpoint returned HTTP '.$response->status().'.',
            ]);

            throw new RuntimeException('Webhook endpoint returned HTTP '.$response->status().'.');
        } catch (ConnectionException $exception) {
            $delivery->update([
                'error' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $delivery = ApiWebhookDelivery::query()->with('endpoint')->find($this->deliveryId);

        if ($delivery === null) {
            return;
        }

        $delivery->update([
            'status' => 'failed',
            'error' => mb_substr((string) ($exception?->getMessage() ?: $delivery->error ?: 'Delivery failed.'), 0, 2000),
        ]);

        $delivery->endpoint?->increment('failure_count');
        $delivery->endpoint?->forceFill(['last_failure_at' => now()])->save();

        Log::warning('Developer webhook delivery failed permanently', [
            'delivery_id' => $delivery->id,
            'endpoint_id' => $delivery->api_webhook_endpoint_id,
            'event_type' => $delivery->event_type,
        ]);

        app(AdminAlertService::class)->send('Developer webhook delivery failed', [
            'Endpoint: '.($delivery->endpoint?->url ?? 'deleted endpoint'),
            'Event: '.$delivery->event_type,
            'Attempts: '.$delivery->attempts,
            'Last error: '.mb_substr((string) $delivery->error, 0, 300),
        ]);
    }
}
