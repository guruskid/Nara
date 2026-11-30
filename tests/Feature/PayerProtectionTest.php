<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PayerProtectionTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_high_value_payment_requires_scam_warning_acknowledgement_and_cooloff(): void
    {
        $order = $this->createNaraOrder(amount: '200000')->order;
        $account = $order->virtualAccount->accountNumber();

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertSee('Extra protection for this payment')
            ->assertDontSee($account);

        $this->post(route('pay.acknowledge', ['token' => $order->publicToken()]), [
            'acknowledged' => '1',
        ])->assertRedirect(route('pay.show', ['token' => $order->publicToken()]));

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertSee('payment details unlock');

        $order->forceFill(['payment_details_available_at' => now()->subMinute()])->save();

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertSee($account);
    }

    public function test_low_value_payment_shows_details_with_warning_banner(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertSee('Stop and verify before you pay')
            ->assertSee($order->virtualAccount->accountNumber());
    }
}
