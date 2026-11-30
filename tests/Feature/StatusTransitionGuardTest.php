<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Settlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class StatusTransitionGuardTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_awaiting_payment_cannot_jump_straight_to_settled(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;

        $this->expectException(InvalidStatusTransitionException::class);

        $order->update(['status' => OrderStatus::Settled->value]);
    }

    public function test_cancelled_order_cannot_be_marked_paid_without_a_manual_verified_collection(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;
        $order->update(['status' => OrderStatus::Cancelled->value]);

        $this->expectException(InvalidStatusTransitionException::class);

        $order->update(['status' => OrderStatus::Processing->value]);
    }

    public function test_processing_order_cannot_be_reopened_after_settlement(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;
        $order->update(['status' => OrderStatus::Paid->value, 'paid_at' => now()]);
        $order->update(['status' => OrderStatus::Processing->value]);
        $order->update(['status' => OrderStatus::Settled->value, 'settled_at' => now()]);

        $this->expectException(InvalidStatusTransitionException::class);

        $order->update(['status' => OrderStatus::Processing->value]);
    }

    public function test_settled_payout_cannot_be_reopened(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;
        $settlement = Settlement::create([
            'payment_order_id' => $order->id,
            'beneficiary_id' => $order->beneficiary_id,
            'gross_minor' => 100_000,
            'gross_currency' => 'NGN',
            'commission_minor' => 0,
            'provider_fee_minor' => 0,
            'net_minor' => 100_000,
            'settlement_currency' => 'NGN',
            'status' => SettlementStatus::Paid->value,
            'idempotency_key' => 'settlement-guard-test:'.$order->id,
        ]);

        $this->expectException(InvalidStatusTransitionException::class);

        $settlement->update(['status' => SettlementStatus::PayoutProcessing->value]);
    }

    public function test_allowed_transition_is_permitted(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;

        $order->update(['status' => OrderStatus::Paid->value, 'paid_at' => now()]);
        $order->update(['status' => OrderStatus::Processing->value]);

        $this->assertSame(OrderStatus::Processing, $order->refresh()->status);
    }
}
