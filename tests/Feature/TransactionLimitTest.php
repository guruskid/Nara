<?php

namespace Tests\Feature;

use App\Services\Risk\TransactionLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class TransactionLimitTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_beneficiary_daily_limit_holds_before_settlement(): void
    {
        config([
            'transaction_limits.beneficiary.daily_minor' => 50_000,
            'transaction_limits.beneficiary.monthly_minor' => 0,
            'transaction_limits.creator.daily_minor' => 0,
            'transaction_limits.creator.monthly_minor' => 0,
            'transaction_limits.device.daily_minor' => 0,
            'transaction_limits.ip.daily_minor' => 0,
        ]);

        $order = $this->createNaraOrder(amount: '1000')->order;

        $order->update(['paid_at' => now()]);

        $order->collections()->create([
            'provider' => 'sandbox',
            'provider_transaction_id' => 'txn_limit_'.$order->id,
            'amount_minor' => 100_000,
            'amount' => '1000.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'received',
            'paid_at' => now(),
        ]);

        $assessment = app(TransactionLimitService::class)->assess($order->refresh());

        $this->assertSame('hold', $assessment['status']);
        $this->assertStringContainsString('Beneficiary daily limit exceeded', implode(' ', $assessment['reasons']));
    }

    public function test_limits_are_clear_under_the_configured_values(): void
    {
        config([
            'transaction_limits.beneficiary.daily_minor' => 1_000_000,
            'transaction_limits.beneficiary.monthly_minor' => 10_000_000,
        ]);

        $order = $this->createNaraOrder(amount: '1000')->order;
        $order->update(['paid_at' => now()]);

        $order->collections()->create([
            'provider' => 'sandbox',
            'provider_transaction_id' => 'txn_limit_clear_'.$order->id,
            'amount_minor' => 100_000,
            'amount' => '1000.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'received',
            'paid_at' => now(),
        ]);

        $assessment = app(TransactionLimitService::class)->assess($order->refresh());

        $this->assertSame('clear', $assessment['status']);
    }
}
