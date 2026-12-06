<?php

namespace Tests\Feature;

use App\Models\PaymentOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class ShortShareLinkTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_short_share_link_redirects_to_the_payment_page(): void
    {
        $result = $this->createNaraOrder();
        $order = $result->order;

        $this->assertSame(12, strlen((string) $order->share_code));

        $this->get(route('pay.short', ['code' => $order->share_code]))
            ->assertRedirect(route('pay.show', ['token' => $result->publicToken]));
    }

    public function test_order_page_shows_the_short_share_link_instead_of_the_long_url(): void
    {
        $result = $this->createNaraOrder();
        $order = $result->order;

        $this->get(route('orders.show', ['token' => $result->managementToken]))
            ->assertOk()
            ->assertSee($order->shortPayUrl())
            ->assertDontSee($order->payUrl());
    }

    public function test_share_code_is_generated_for_orders_created_before_the_column_existed(): void
    {
        $order = $this->createNaraOrder()->order;
        $order->forceFill(['share_code' => null])->saveQuietly();

        $code = $order->shareCode();

        $this->assertSame(12, strlen($code));
        $this->assertSame($code, PaymentOrder::query()->findOrFail($order->id)->share_code);
    }

    public function test_short_qr_code_encodes_the_short_link(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->get(route('pay.short.qr', ['code' => $order->share_code]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_unknown_short_code_returns_not_found(): void
    {
        $this->get('/p/unknowncode12')->assertNotFound();
        $this->get('/p/unknowncode12/qr.png')->assertNotFound();
    }
}
