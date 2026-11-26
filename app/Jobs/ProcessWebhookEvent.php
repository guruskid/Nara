<?php

namespace App\Jobs;

use App\Enums\PayoutStatus;
use App\Enums\WebhookStatus;
use App\Models\PaymentOrder;
use App\Models\Payout;
use App\Models\WebhookEvent;
use App\Services\Collections\CollectionOutcome;
use App\Services\Collections\CollectionService;
use App\Services\Payments\DTO\ProviderWebhookEvent;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Settlements\SettlementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessWebhookEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 120, 300];

    public function __construct(public readonly int $webhookEventId) {}

    public function handle(
        PaymentProviderManager $providers,
        CollectionService $collections,
        SettlementService $settlements,
    ): void {
        $webhook = WebhookEvent::query()->find($this->webhookEventId);

        if ($webhook === null || in_array($webhook->status, [WebhookStatus::Processed->value, WebhookStatus::Duplicate->value, WebhookStatus::InvalidSignature->value], true)) {
            return;
        }

        $webhook->update(['status' => WebhookStatus::Processing->value, 'attempts' => $webhook->attempts + 1]);

        try {
            $provider = $providers->driver($webhook->provider);
            $event = $provider->parseWebhook($webhook->payload ?? []);

            if ($event->type === ProviderWebhookEvent::COLLECTION_SUCCESSFUL) {
                $outcome = $collections->handleWebhook($event, $webhook);

                if (CollectionOutcome::isSettlementEligible($outcome)) {
                    $order = PaymentOrder::query()
                        ->where('public_reference', $event->orderReference)
                        ->orWhere('provider_reference', $event->orderReference)
                        ->first();

                    if ($order !== null) {
                        ProcessSuccessfulPayment::dispatch($order->id);
                    }
                }

                $webhook->update([
                    'status' => $outcome === CollectionOutcome::DUPLICATE
                        ? WebhookStatus::Duplicate->value
                        : WebhookStatus::Processed->value,
                    'processed_at' => now(),
                ]);

                return;
            }

            if (in_array($event->type, [ProviderWebhookEvent::PAYOUT_SUCCESSFUL, ProviderWebhookEvent::PAYOUT_FAILED, ProviderWebhookEvent::PAYOUT_REVERSED], true)) {
                $payout = $this->findPayout($event);

                if ($payout === null) {
                    $webhook->update([
                        'status' => WebhookStatus::Ignored->value,
                        'failure_reason' => 'No payout matched this event.',
                        'processed_at' => now(),
                    ]);

                    return;
                }

                if ($event->type === ProviderWebhookEvent::PAYOUT_SUCCESSFUL) {
                    if ($payout->status !== PayoutStatus::Successful) {
                        $settlements->payoutSucceeded($payout->settlement, $payout);
                    }
                } else {
                    $settlements->payoutFailed(
                        $payout->settlement,
                        $payout,
                        $event->reason ?? 'Provider reported payout '.$event->type,
                    );
                }

                $webhook->update(['status' => WebhookStatus::Processed->value, 'processed_at' => now()]);

                return;
            }

            $webhook->update([
                'status' => WebhookStatus::Ignored->value,
                'failure_reason' => 'Unhandled provider event type: '.$event->type,
                'processed_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $webhook->update([
                'status' => WebhookStatus::Failed->value,
                'failure_reason' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            Log::error('Webhook processing failed', [
                'webhook_event_id' => $webhook->id,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function findPayout(ProviderWebhookEvent $event): ?Payout
    {
        $reference = $event->orderReference !== '' ? $event->orderReference : (string) $event->providerReference;

        if ($reference === '') {
            return null;
        }

        return Payout::query()
            ->where('client_reference', $reference)
            ->orWhere('provider_reference', $reference)
            ->latest('id')
            ->first();
    }
}
