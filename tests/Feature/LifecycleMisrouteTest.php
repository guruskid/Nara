<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class LifecycleMisrouteTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_payment_to_a_retired_account_for_another_order_is_misrouted_and_not_credited(): void
    {
        $first = $this->createNaraOrder()->order;
        $second = $this->createNaraOrder()->order;

        $retiredAccount = $first->virtualAccount;
        $retiredNumber = $retiredAccount->accountNumber();

        app(OrderService::class)->expire($first);

        $this->assertTrue($first->refresh()->isArchived() === false);
        $this->assertTrue($first->refresh()->status === OrderStatus::Expired);

        $response = $this->sendSandboxCollectionWebhook([
            'order_reference' => $second->public_reference,
            'transaction_id' => 'txn_misrouted_1',
            'amount_minor' => 10_000_000,
            'currency' => 'NGN',
            'account_number' => $retiredNumber,
            'bank_code' => $retiredAccount->bank_code,
        ]);

        $response->assertOk();

        $second->refresh();
        $this->assertNull($second->paid_at);
        $this->assertNotSame(OrderStatus::Paid, $second->status);

        $this->assertDatabaseHas('payment_recoveries', [
            'provider_transaction_id' => 'txn_misrouted_1',
            'status' => 'unmatched',
        ]);

        $this->assertDatabaseHas('collection_attempts', [
            'payment_order_id' => $second->id,
            'status' => 'misrouted',
        ]);
    }
}
