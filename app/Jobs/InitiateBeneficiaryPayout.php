<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Exceptions\RiskHoldException;
use App\Models\Settlement;
use App\Services\Settlements\PayoutService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class InitiateBeneficiaryPayout implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public readonly int $settlementId) {}

    public function handle(PayoutService $payouts): void
    {
        $settlement = Settlement::query()->find($this->settlementId);

        if ($settlement === null) {
            return;
        }

        if (in_array($settlement->status, [SettlementStatus::Paid, SettlementStatus::Failed], true)) {
            return;
        }

        if ($settlement->status !== SettlementStatus::Ready && $settlement->payouts()->exists()) {
            $payout = $settlement->payouts()->latest('id')->first();

            if ($payout !== null && in_array($payout->status, [PayoutStatus::Pending, PayoutStatus::Processing, PayoutStatus::Unknown, PayoutStatus::Initiated], true)) {
                VerifyPayoutStatus::dispatch($payout->id, 1)
                    ->delay(now()->addSeconds((int) config('nara.payout.status_check_delay_seconds', 60)))
                    ->onQueue('payouts');
            }

            return;
        }

        try {
            $payout = $payouts->initiate($settlement);
        } catch (RiskHoldException $exception) {
            Log::notice('Payout held by risk controls', [
                'settlement_id' => $settlement->id,
                'message' => $exception->getMessage(),
            ]);

            return;
        } catch (\Throwable $exception) {
            Log::critical('Payout job failed before a payout could be confirmed', [
                'settlement_id' => $settlement->id,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        if (in_array($payout->status, [PayoutStatus::Pending, PayoutStatus::Processing, PayoutStatus::Unknown, PayoutStatus::Initiated], true)) {
            VerifyPayoutStatus::dispatch($payout->id, 1)
                ->delay(now()->addSeconds((int) config('nara.payout.status_check_delay_seconds', 60)))
                ->onQueue('payouts');
        }
    }

    public function failed(\Throwable $exception): void
    {
        $settlement = Settlement::query()->find($this->settlementId);

        if ($settlement === null) {
            return;
        }

        $order = $settlement->order;

        $settlement->update([
            'status' => SettlementStatus::OnHold->value,
            'failure_reason' => mb_substr($exception->getMessage(), 0, 2000),
        ]);

        if ($order !== null) {
            $order->update([
                'status' => OrderStatus::RequiresReview->value,
                'requires_review' => true,
                'metadata' => array_merge($order->metadata ?? [], [
                    'review_reason' => 'Payout initiation failed. Manual provider reconciliation required before retry.',
                ]),
            ]);
        }

        Log::critical('Payout initiation job exhausted retries', ['settlement_id' => $settlement->id, 'message' => $exception->getMessage()]);
    }
}
