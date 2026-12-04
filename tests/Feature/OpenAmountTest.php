<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Models\Payout;
use App\Models\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class OpenAmountTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        SystemSetting::query()->updateOrCreate(
            ['key' => 'beneficiary_kyc_threshold_NGN_minor'],
            ['value' => 500000000, 'type' => 'integer', 'group' => 'risk', 'label' => 'Test KYC threshold'],
        );
    }

    public function test_payer_chooses_amount_moves_to_bank_page(): void
    {
        $this->post(route('create.currency.store'), ['collection_currency' => 'GHS'])
            ->assertRedirect(route('create.amount'));

        $this->post(route('create.amount.store'), ['expiry_minutes' => 60])
            ->assertRedirect(route('create.beneficiary'));

        $draft = session('nara.order_draft');
        $this->assertNull($draft['amount']);
        $this->assertTrue($draft['is_open_amount']);
    }

    public function test_change_currency_link_resets_the_wizard(): void
    {
        $this->post(route('create.currency.store'), ['collection_currency' => 'NGN']);

        $this->get(route('create.amount'))
            ->assertOk()
            ->assertSee(route('create.start', ['new' => 1]));

        $this->get(route('create.start', ['new' => 1]))->assertOk();
        $this->assertNull(session('nara.order_draft'));
    }

    public function test_open_amount_ngn_order_calculates_commission_from_amount_received(): void
    {
        $order = $this->createNaraOrder(Currency::NGN, null)->order;

        $this->assertTrue($order->isOpenAmount());
        $this->assertNull($order->collection_amount_minor);
        $this->assertNull($order->net_settlement_amount_minor);

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 5_000_000,
            'currency' => 'NGN',
        ])->assertOk();

        $order->refresh()->load(['settlement', 'settlement.payouts']);

        $this->assertSame(OrderStatus::Settled, $order->status);
        $this->assertSame(5_000_000, $order->collection_amount_minor);
        $this->assertSame(100_000, $order->commission_amount_minor);
        $this->assertSame(4_900_000, $order->net_settlement_amount_minor);
        $this->assertSame(4_900_000, $order->settlement->net_minor);
    }

    public function test_open_amount_african_currency_is_converted_and_settled_in_naira(): void
    {
        $order = $this->createNaraOrder(Currency::GHS, null)->order;

        $this->assertTrue($order->isOpenAmount());
        $this->assertSame(Currency::GHS, $order->collection_currency);
        $this->assertSame(Currency::NGN, $order->settlement_currency);

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 25_000,
            'currency' => 'GHS',
        ])->assertOk();

        $order->refresh()->load(['settlement', 'settlement.payouts', 'conversions']);

        $this->assertSame(OrderStatus::Settled, $order->status);
        $this->assertSame(25_000, $order->collection_amount_minor);
        $this->assertSame(2_450_000, $order->settlement->gross_minor);
        $this->assertSame(36_750, $order->settlement->commission_minor);
        $this->assertSame(12_250, $order->settlement->provider_fee_minor);
        $this->assertSame(2_401_000, $order->settlement->net_minor);
        $this->assertSame('98.000000000000', $order->exchange_rate);
        $this->assertCount(1, $order->conversions);
        $this->assertSame(1, Payout::query()->count());
    }

    public function test_close_amount_african_currency_uses_quote_at_creation(): void
    {
        $order = $this->createNaraOrder(Currency::KES, '1000')->order;

        $this->assertFalse($order->isOpenAmount());
        $this->assertSame(1_000_00, $order->collection_amount_minor);
        $this->assertSame('11.60000000', $order->commission_snapshot['rate']);
        $this->assertSame(1_160_000, $order->commission_snapshot['gross_minor']);
    }
}
