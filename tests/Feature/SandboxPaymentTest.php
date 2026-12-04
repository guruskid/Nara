<?php

namespace Tests\Feature;

use App\Services\Settlements\ReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class SandboxPaymentTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_provider_lookup_finds_a_posted_sandbox_payment(): void
    {
        $order = $this->createNaraOrder(amount: '50000')->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'transaction_id' => 'sandbox-late-lookup-1',
            'amount_minor' => 5_000_000,
            'currency' => 'NGN',
        ])->assertOk();

        $lookup = app(ReconciliationService::class)->providerLookup($order->refresh());

        $this->assertSame('successful', $lookup['status']);
        $this->assertSame(5_000_000, $lookup['amount_minor']);
        $this->assertSame('sandbox-late-lookup-1', $lookup['transaction_id']);
    }
}
