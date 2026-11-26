<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrderEvent;
use App\Models\Payout;
use App\Services\Settlements\PayoutService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class VerifyPayoutStatus implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly int $payoutId,
        public readonly int $attempt = 1,
    ) {}

    public function handle(PayoutService $payouts): void
    {
        $payout = Payout::query()->find($this->payoutId);

        if ($payout === null || $payout->status->isTerminal()) {
            return;
        }

        $payout = $payouts->verify($payout);

        if ($payout->status->isTerminal()) {
            return;
        }

        $maxAttempts = (int) config('nara.payout.max_attempts', 5);

        if ($this->attempt >= $maxAttempts) {
            $this->holdForManualReview($payout);

            return;
        }

        $backoff = (array) config('nara.payout.retry_backoff_minutes', [5, 15, 60, 240, 720]);
        $minutes = (int) ($backoff[$this->attempt - 1] ?? end($backoff) ?: 15);

        self::dispatch($payout->id, $this->attempt + 1)
            ->delay(now()->addMinutes($minutes))
            ->onQueue('payouts');
    }

    private function holdForManualReview(Payout $payout): void
    {
        $settlement = $payout->settlement;
        $order = $settlement->order;

        $payout->update(['status' => PayoutStatus::Unknown->value, 'last_checked_at' => now()]);
        $settlement->update([
            'status' => SettlementStatus::OnHold->value,
            'failure_reason' => 'Payout status could not be confirmed after repeated checks.',
        ]);
        $order->update([
            'status' => OrderStatus::RequiresReview->value,
            'requires_review' => true,
            'metadata' => array_merge($order->metadata ?? [], [
                'review_reason' => 'Payout status unresolved. Manual provider reconciliation required before any retry.',
            ]),
        ]);

        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => 'payout.unresolved',
            'description' => 'Payout status unresolved after repeated checks. Manual reconciliation required.',
            'actor_type' => 'system',
            'occurred_at' => now(),
        ]);

        Log::critical('Payout unresolved; administrator attention required', [
            'payout_id' => $payout->id,
            'settlement_id' => $settlement->id,
        ]);
    }
}
