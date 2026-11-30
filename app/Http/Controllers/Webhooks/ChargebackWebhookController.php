<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\ChargebackEvent as ChargebackEventRecord;
use App\Services\Compliance\Chargebacks\ChargebackProviderManager;
use App\Services\Compliance\Chargebacks\ChargebackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ChargebackWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $provider,
        ChargebackProviderManager $providers,
        ChargebackService $chargebacks,
    ): JsonResponse {
        $adapter = $providers->for($provider);

        if ($adapter === null) {
            return response()->json(['message' => 'Unknown chargeback provider.'], 404);
        }

        if (! $adapter->isConfigured()) {
            return response()->json(['message' => 'Chargeback provider is not configured.'], 503);
        }

        if (! $adapter->verifyWebhook($request)) {
            Log::warning('Rejected chargeback webhook with invalid signature', ['provider' => $provider, 'ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        $raw = $request->getContent();
        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];
        $event = $adapter->parseWebhook($payload, $raw);

        $record = ChargebackEventRecord::query()->firstOrCreate(
            ['idempotency_key' => $event->idempotencyKey()],
            [
                'provider' => $event->provider,
                'event_type' => $event->eventType,
                'payload' => $payload,
                'status' => 'received',
            ],
        );

        if (! $record->wasRecentlyCreated && $record->status === 'processed') {
            return response()->json(['status' => 'duplicate']);
        }

        try {
            $chargebacks->handle($event);
            $record->update(['status' => 'processed', 'processed_at' => now(), 'failure_reason' => null]);
        } catch (\Throwable $exception) {
            $record->update(['status' => 'failed', 'failure_reason' => mb_substr($exception->getMessage(), 0, 2000)]);
            Log::error('Chargeback event processing failed', ['provider' => $provider, 'message' => $exception->getMessage()]);

            return response()->json(['message' => 'Chargeback event could not be processed.'], 500);
        }

        return response()->json(['status' => 'accepted']);
    }
}
