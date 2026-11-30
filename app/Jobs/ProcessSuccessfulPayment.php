<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use App\Services\Admin\EmergencyControlService;
use App\Services\Compliance\BeneficiaryVerificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessSuccessfulPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $orderId) {}

    public function handle(BeneficiaryVerificationService $verification): void
    {
        $order = PaymentOrder::query()->find($this->orderId);

        if ($order === null || $order->paid_at === null) {
            return;
        }

        if ($order->status === OrderStatus::Settled || $order->settlement?->status === SettlementStatus::Paid) {
            return;
        }

        if (app(EmergencyControlService::class)->enabled('pause_settlements')) {
            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'settlement.emergency_paused',
                'description' => 'Automatic settlement paused by an emergency control.',
                'actor_type' => 'system',
                'occurred_at' => now(),
            ]);

            return;
        }

        $verificationResult = $verification->evaluatePayment($order);

        if ($verificationResult['hold']) {
            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'settlement.blocked_by_verification',
                'description' => $verificationResult['reason'] ?? 'Settlement held pending verification.',
                'actor_type' => 'system',
                'occurred_at' => now(),
            ]);

            return;
        }

        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => 'settlement.queued',
            'description' => 'Settlement pipeline queued after verified collection.',
            'actor_type' => 'system',
            'occurred_at' => now(),
        ]);

        CalculateTransactionFees::dispatch($order->id)->onQueue('settlements');
    }
}
