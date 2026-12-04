<?php

namespace Tests\Feature;

use App\Enums\CollectionStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Jobs\ProcessSuccessfulPayment;
use App\Models\AdminUser;
use App\Models\Collection;
use App\Models\Payout;
use App\Models\Settlement;
use App\Models\SystemSetting;
use App\Models\WebhookEvent;
use App\Services\Collections\CollectionService;
use App\Services\Orders\OrderService;
use App\Services\Settlements\ReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class WebhookProcessingTest extends TestCase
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

    public function test_valid_webhook_records_collection_and_automatically_settles(): void
    {
        $order = $this->createNaraOrder()->order;

        $response = $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
            'currency' => 'NGN',
        ]);

        $response->assertOk()->assertJson(['status' => 'accepted']);

        $order->refresh()->load(['collections', 'settlement', 'settlement.payouts']);

        $this->assertSame(OrderStatus::Settled, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($order->settled_at);
        $this->assertCount(1, $order->collections);
        $this->assertSame(CollectionStatus::Received, $order->collections->first()->status);
        $this->assertSame(SettlementStatus::Paid, $order->settlement->status);
        $this->assertSame(PayoutStatus::Successful, $order->settlement->payouts->first()->status);
        $this->assertSame(9_800_000, $order->settlement->net_minor);

        foreach (['order_created', 'payment_received', 'settlement_initiated', 'settlement_successful'] as $template) {
            $this->assertDatabaseHas('notifications', [
                'payment_order_id' => $order->id,
                'template' => $template,
                'channel' => 'email',
                'status' => 'sent',
            ]);
        }
    }

    public function test_duplicate_webhook_does_not_duplicate_collection_or_payout(): void
    {
        $order = $this->createNaraOrder()->order;
        $eventId = 'evt_duplicate_test';

        $payload = [
            'event_id' => $eventId,
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
            'transaction_id' => 'txn_duplicate_test',
        ];

        $this->sendSandboxCollectionWebhook($payload)->assertOk();
        $this->sendSandboxCollectionWebhook($payload)->assertOk();

        $this->assertSame(1, Collection::query()->count());
        $this->assertSame(1, Payout::query()->count());
        $this->assertSame(1, Settlement::query()->count());
        $this->assertSame(1, WebhookEvent::query()->where('signature_valid', true)->count());
    }

    public function test_invalid_webhook_signature_is_rejected_and_logged(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
        ], 'definitely-wrong')->assertStatus(400);

        $this->assertSame(0, Collection::query()->count());
        $this->assertDatabaseHas('webhook_events', ['signature_valid' => false, 'status' => 'invalid_signature']);
    }

    public function test_underpayment_is_flagged_for_manual_review_and_not_settled(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 9_000_000,
        ])->assertOk();

        $order->refresh();

        $this->assertSame(OrderStatus::RequiresReview, $order->status);
        $this->assertTrue($order->requires_review);
        $this->assertNull($order->settled_at);
        $this->assertSame(0, Settlement::query()->count());
        $this->assertDatabaseHas('collection_attempts', ['payment_order_id' => $order->id, 'status' => 'mismatch']);
    }

    public function test_overpayment_is_flagged_for_manual_review(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 11_000_000,
        ])->assertOk();

        $this->assertSame(OrderStatus::RequiresReview, $order->refresh()->status);
        $this->assertSame(0, Settlement::query()->count());
    }

    public function test_late_payment_is_not_discarded_but_held_for_review(): void
    {
        $order = $this->createNaraOrder()->order;
        app(OrderService::class)->expire($order);

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
        ])->assertOk();

        $order->refresh();

        $this->assertSame(OrderStatus::RequiresReview, $order->status);
        $this->assertTrue($order->requires_review);
        $this->assertNull($order->settled_at);
        $this->assertDatabaseHas('collection_attempts', ['payment_order_id' => $order->id, 'status' => 'late']);
    }

    public function test_late_payment_can_be_reconciled_and_settles_after_admin_approval(): void
    {
        $order = $this->createNaraOrder()->order;
        app(OrderService::class)->expire($order);

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
            'transaction_id' => 'txn_late_approved',
        ])->assertOk();

        $order->refresh();
        $lateCollection = $order->collections()->firstOrFail();

        $this->assertSame(CollectionStatus::Late, $lateCollection->status);
        $this->assertSame(OrderStatus::RequiresReview, $order->status);

        $admin = AdminUser::query()->firstOrFail();
        $accepted = app(CollectionService::class)->acceptVerifiedException(
            $order,
            $order->collectionMoney(),
            $lateCollection->provider_transaction_id,
            'sandbox',
            $admin,
            'Provider statement confirms the late payment.',
        );

        ProcessSuccessfulPayment::dispatch($accepted->id);

        $accepted->refresh()->load('collections');

        $this->assertSame(OrderStatus::Settled, $accepted->status);
        $this->assertSame(CollectionStatus::Received, $accepted->collections->first()->status);
        $this->assertNotNull($accepted->settled_at);
    }

    public function test_expiry_command_expires_unpaid_orders(): void
    {
        $order = $this->createNaraOrder()->order;
        $order->update(['payment_expires_at' => now()->subMinute()]);

        $this->artisan('nara:expire-orders')->assertSuccessful();

        $this->assertSame(OrderStatus::Expired, $order->refresh()->status);
        $this->assertDatabaseHas('payment_order_events', ['payment_order_id' => $order->id, 'event_type' => 'order.expired']);
    }

    public function test_refund_is_recorded_when_provider_supports_it(): void
    {
        $order = $this->createNaraOrder()->order;
        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
        ])->assertOk();

        $admin = AdminUser::query()->firstOrFail();
        $refund = app(ReconciliationService::class)->refund($order->refresh(), $admin, $order->refundableMoney(), 'Customer requested refund');

        $this->assertSame('completed', $refund->status);
        $this->assertDatabaseHas('financial_ledger', ['entry_type' => 'refund', 'payment_order_id' => $order->id]);
    }

    public function test_webhook_for_unknown_order_is_logged_as_unmatched(): void
    {
        $this->sendSandboxCollectionWebhook([
            'order_reference' => 'NARA-DOESNOTEXIST',
            'amount_minor' => 10_000_000,
        ])->assertOk();

        $this->assertDatabaseHas('collection_attempts', ['status' => 'unmatched']);
    }
}
