<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrder;
use App\Models\PaymentProvider;
use App\Models\Payout;
use App\Models\SystemSetting;
use App\Services\Settlements\PayoutService;
use App\Services\Settlements\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PayoutReliabilityTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_payout_initiation_is_idempotent(): void
    {
        $order = $this->readyOrder();

        $first = app(PayoutService::class)->initiate($order->settlement);
        $second = app(PayoutService::class)->initiate($order->settlement->refresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Payout::query()->where('settlement_id', $order->settlement->id)->count());
    }

    public function test_definitive_provider_rejection_marks_payout_failed_and_order_for_review(): void
    {
        config([
            'payments.providers.fincra.api_key' => 'fincra-key',
            'payments.providers.fincra.business_id' => 'business-1',
        ]);

        PaymentProvider::query()->where('slug', 'fincra')->update([
            'enabled' => true,
            'capabilities' => ['payout', 'conversion', 'bank_verification'],
            'collection_currencies' => [],
        ]);
        SystemSetting::updateOrCreate(['key' => 'payout_provider'], ['value' => 'fincra', 'type' => 'string', 'group' => 'providers', 'label' => 'Payout provider']);

        Http::fake([
            'https://sandboxapi.fincra.com/disbursements/payouts' => Http::response([
                'status' => 'error',
                'message' => 'Beneficiary account is invalid',
            ], 422),
        ]);

        $order = $this->readyOrder();
        $payout = app(PayoutService::class)->initiate($order->settlement);

        $this->assertSame(PayoutStatus::Failed, $payout->status);
        $this->assertSame(SettlementStatus::Failed, $order->settlement->refresh()->status);
        $this->assertSame(OrderStatus::RequiresReview, $order->refresh()->status);
        $this->assertNull($order->settled_at);
        $this->assertSame(0, Payout::query()->where('status', PayoutStatus::Successful->value)->count());
    }

    public function test_provider_timeout_leaves_payout_unknown_and_does_not_retry_blindly(): void
    {
        config([
            'payments.providers.fincra.api_key' => 'fincra-key',
            'payments.providers.fincra.business_id' => 'business-1',
        ]);

        PaymentProvider::query()->where('slug', 'fincra')->update([
            'enabled' => true,
            'capabilities' => ['payout', 'conversion', 'bank_verification'],
            'collection_currencies' => [],
        ]);
        SystemSetting::updateOrCreate(['key' => 'payout_provider'], ['value' => 'fincra', 'type' => 'string', 'group' => 'providers', 'label' => 'Payout provider']);

        Http::fake([
            'https://sandboxapi.fincra.com/disbursements/payouts' => Http::response(['message' => 'Provider unavailable'], 503),
        ]);

        $order = $this->readyOrder();
        $payout = app(PayoutService::class)->initiate($order->settlement);

        $this->assertSame(PayoutStatus::Unknown, $payout->status);
        $this->assertSame(OrderStatus::Processing, $order->refresh()->status);
        $this->assertNull($order->settled_at);

        $again = app(PayoutService::class)->initiate($order->settlement->refresh());
        $this->assertSame($payout->id, $again->id);
        $this->assertSame(1, Payout::query()->count());
    }

    private function readyOrder(): PaymentOrder
    {
        $order = $this->createNaraOrder()->order;
        $order->update([
            'status' => OrderStatus::Paid->value,
            'paid_at' => now(),
        ]);
        $order->collections()->create([
            'provider' => 'sandbox',
            'provider_transaction_id' => 'txn_ready_'.$order->id,
            'amount_minor' => 10_000_000,
            'amount' => '100000.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'received',
            'paid_at' => now(),
        ]);
        app(SettlementService::class)->prepare($order);

        return $order->refresh()->load('settlement');
    }
}
