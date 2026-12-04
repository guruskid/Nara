<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingCalculatorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ngn_pricing_calculator_returns_net_settlement(): void
    {
        $this->postJson(route('pricing.estimate'), [
            'currency' => 'NGN',
            'amount' => '100000',
        ])->assertOk()
            ->assertJsonPath('data.amount', '100000.00')
            ->assertJsonPath('data.commission', '2000.00')
            ->assertJsonPath('data.net', '98000.00')
            ->assertJsonPath('data.settlement_currency', 'NGN');
    }

    public function test_african_currency_pricing_uses_live_quote(): void
    {
        $this->postJson(route('pricing.estimate'), [
            'currency' => 'GHS',
            'amount' => '250',
        ])->assertOk()
            ->assertJsonPath('data.rate', '98.00000000')
            ->assertJsonPath('data.gross', '24500.00')
            ->assertJsonPath('data.commission', '367.50')
            ->assertJsonPath('data.provider_fee', '122.50')
            ->assertJsonPath('data.net', '24010.00');
    }

    public function test_ngn_nara_commission_is_capped_at_two_thousand_naira(): void
    {
        $this->postJson(route('pricing.estimate'), [
            'currency' => 'NGN',
            'amount' => '30000000',
        ])->assertOk()
            ->assertJsonPath('data.commission', '5000.00')
            ->assertJsonPath('data.net', '29995000.00');
    }

    public function test_pricing_calculator_validates_currency_and_amount(): void
    {
        $this->postJson(route('pricing.estimate'), ['currency' => 'XXX', 'amount' => '100'])
            ->assertStatus(422);

        $this->postJson(route('pricing.estimate'), ['currency' => 'NGN', 'amount' => '0'])
            ->assertStatus(422);
    }

    public function test_pricing_page_contains_live_calculator(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('Live pricing calculator')
            ->assertSee('Estimated settlement')
            ->assertSee('Commission is locked at creation')
            ->assertDontSee('Current commission rules');
    }
}
