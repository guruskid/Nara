<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\AdminUser;
use App\Models\PaymentOrder;
use App\Models\SettlementHold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PaymentReviewDisplayTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_review_messages_are_hidden_until_a_payment_is_received(): void
    {
        $result = $this->createNaraOrder(amount: '1000');
        $order = $result->order;

        $order->update([
            'requires_review' => true,
            'risk_status' => 'review',
            'risk_reason' => 'Risk review before payment.',
        ]);

        $order->refresh();

        $this->assertFalse($order->hasReceivedPayment());

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertDontSee('Payment is under review')
            ->assertSee('Payment instructions');

        $this->get(route('orders.show', ['token' => $result->managementToken]))
            ->assertOk()
            ->assertDontSee('This payment needs review')
            ->assertDontSee('Under review');
    }

    public function test_paid_order_under_compliance_review_shows_the_actual_reason(): void
    {
        $result = $this->createNaraOrder(amount: '1000');
        $order = $result->order;

        $order->collections()->create([
            'provider' => 'sandbox',
            'provider_transaction_id' => 'txn_compliance_'.$order->id,
            'amount_minor' => 1_000_000,
            'amount' => '1000.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'received',
            'paid_at' => now(),
        ]);

        $order->update([
            'status' => OrderStatus::Paid->value,
            'paid_at' => now(),
            'risk_status' => 'review',
            'risk_score' => 80,
            'risk_reason' => 'Compliance review required before settlement.',
            'requires_review' => true,
        ]);

        $this->get(route('orders.show', ['token' => $result->managementToken]))
            ->assertOk()
            ->assertSee('This payment needs review')
            ->assertSee('Compliance review required before settlement.')
            ->assertDontSee('A provider event did not match this request.');
    }

    public function test_needs_review_scope_excludes_expired_and_archived_orders(): void
    {
        $result = $this->createNaraOrder(amount: '1000');
        $order = $result->order;

        $order->update(['requires_review' => true, 'risk_status' => 'review']);
        $this->assertTrue(PaymentOrder::query()->needsReview()->whereKey($order->id)->exists());

        $order->update(['status' => OrderStatus::Expired->value]);
        $this->assertFalse(PaymentOrder::query()->needsReview()->whereKey($order->id)->exists());

        $order->update(['status' => OrderStatus::RequiresReview->value]);
        $this->assertTrue(PaymentOrder::query()->needsReview()->whereKey($order->id)->exists());

        $order->update(['archived_at' => now()]);
        $this->assertFalse(PaymentOrder::query()->needsReview()->whereKey($order->id)->exists());
    }

    public function test_admin_order_page_shows_and_releases_a_settlement_hold(): void
    {
        $result = $this->createNaraOrder(amount: '1000');
        $order = $result->order;

        $order->update([
            'status' => OrderStatus::Paid->value,
            'paid_at' => now(),
            'requires_review' => true,
            'risk_status' => 'review',
            'risk_score' => 80,
            'risk_reason' => 'Compliance review required before settlement.',
        ]);

        $hold = SettlementHold::query()->create([
            'payment_order_id' => $order->id,
            'beneficiary_id' => $order->beneficiary_id,
            'amount_minor' => 12_345,
            'currency' => 'NGN',
            'hold_reason' => 'Compliance review required before settlement.',
            'hold_status' => 'active',
        ]);

        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Settlement hold')
            ->assertSee('Compliance review required before settlement.')
            ->assertSee('Release hold and settle');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.settlement-holds.release', $hold), [
                'reason' => 'Provider evidence and beneficiary identity verified.',
            ])
            ->assertRedirect();

        $this->assertSame('released', $hold->refresh()->hold_status);
        $this->assertSame('clear', $order->refresh()->risk_status);
        $this->assertSame(0, $order->risk_score);
    }

    public function test_admin_reconciliation_decision_is_hidden_until_a_payment_is_received(): void
    {
        $result = $this->createNaraOrder(amount: '1000');
        $order = $result->order;

        $order->update([
            'requires_review' => true,
            'risk_status' => 'review',
            'risk_reason' => 'Risk review before payment.',
        ]);

        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertDontSee('Reconciliation decision')
            ->assertDontSee('Review payment ↓');

        $order->collections()->create([
            'provider' => 'sandbox',
            'provider_transaction_id' => 'txn_decision_'.$order->id,
            'amount_minor' => 90_000,
            'amount' => '900.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'mismatch',
            'paid_at' => now(),
        ]);

        $order->update(['status' => OrderStatus::RequiresReview->value]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.orders.show', $order->refresh()))
            ->assertOk()
            ->assertSee('Reconciliation decision');
    }

    public function test_review_messages_appear_after_a_mismatched_payment_is_recorded(): void
    {
        $result = $this->createNaraOrder(amount: '1000');
        $order = $result->order;

        $order->collections()->create([
            'provider' => 'sandbox',
            'provider_transaction_id' => 'txn_review_'.$order->id,
            'amount_minor' => 90_000,
            'amount' => '900.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'mismatch',
            'paid_at' => now(),
        ]);

        $order->update([
            'status' => OrderStatus::RequiresReview->value,
            'requires_review' => true,
            'metadata' => array_merge((array) $order->metadata, [
                'review_reason' => 'Payment amount does not match the requested amount.',
            ]),
        ]);

        $order->refresh();

        $this->assertTrue($order->hasReceivedPayment());

        $this->get(route('pay.show', ['token' => $order->publicToken()]))
            ->assertOk()
            ->assertSee('Payment is under review');

        $this->get(route('orders.show', ['token' => $result->managementToken]))
            ->assertOk()
            ->assertSee('This payment needs review')
            ->assertSee('Payment amount does not match the requested amount.');
    }
}
