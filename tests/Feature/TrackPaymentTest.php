<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class TrackPaymentTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_track_page_shows_safe_status_by_reference(): void
    {
        $order = $this->createNaraOrder()->order;

        $response = $this->get(route('track', ['reference' => $order->public_reference]));

        $response->assertOk()
            ->assertSee($order->public_reference)
            ->assertSee('Payment request');

        $response->assertDontSee($order->virtualAccount->accountNumber());
        $response->assertDontSee($order->beneficiary->account_name);
    }

    public function test_track_page_can_find_a_collection_provider_transaction_id(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
            'transaction_id' => 'bank_txn_123456',
        ])->assertOk();

        $this->get(route('track', ['reference' => 'bank_txn_123456']))
            ->assertOk()
            ->assertSee($order->public_reference);
    }

    public function test_track_page_can_find_transactions_by_creator_email(): void
    {
        $order = $this->createNaraOrder(email: 'lookup@example.com')->order;

        $this->get(route('track', ['reference' => 'lookup@example.com']))
            ->assertOk()
            ->assertSee('Transactions for lookup@example.com')
            ->assertSee($order->public_reference)
            ->assertDontSee($order->virtualAccount->accountNumber())
            ->assertDontSee($order->beneficiary->account_name);
    }

    public function test_email_lookup_is_case_insensitive(): void
    {
        $order = $this->createNaraOrder(email: 'LookupCase@Example.com')->order;

        $this->get(route('track', ['reference' => 'lookupcase@example.com']))
            ->assertOk()
            ->assertSee($order->public_reference);
    }

    public function test_track_page_reports_unknown_references_without_leaking_data(): void
    {
        $this->get(route('track', ['reference' => 'NARA-NOTFOUND']))
            ->assertOk()
            ->assertSee('No payment request matched that reference');
    }

    public function test_developer_page_is_available(): void
    {
        $this->get(route('developers'))
            ->assertOk()
            ->assertSee('Developer API')
            ->assertSee('/api/v1/payment-orders');
    }
}
