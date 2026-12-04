<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Exceptions\RiskHoldException;
use App\Models\AdminUser;
use App\Models\PaymentOrder;
use App\Models\PayoutDestinationAssessment;
use App\Models\SystemSetting;
use App\Services\Settlements\PayoutService;
use App\Services\Settlements\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PayoutIntelligenceTest extends TestCase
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

    public function test_payout_destination_mismatch_holds_settlement_before_provider_payout(): void
    {
        $order = $this->readyOrder();

        $order->beneficiary->update([
            'full_name' => 'Test Creator',
            'account_name' => 'Unrelated Mule Ventures Ltd',
        ]);

        try {
            app(PayoutService::class)->initiate($order->settlement->fresh());
            $this->fail('Expected the payout destination hold to block the payout.');
        } catch (RiskHoldException $exception) {
            $this->assertSame('Payout destination requires review.', $exception->getMessage());
        }

        $this->assertSame(SettlementStatus::OnHold, $order->settlement->refresh()->status);
        $this->assertSame('review', $order->refresh()->risk_status);
        $this->assertTrue($order->requires_review);

        $assessment = PayoutDestinationAssessment::query()->where('payment_order_id', $order->id)->latest('id')->firstOrFail();
        $this->assertGreaterThanOrEqual(70, $assessment->risk_score);
        $this->assertContains('Account name does not closely match the verified profile name.', (array) $assessment->triggered_rules);

        $this->assertDatabaseHas('payment_order_events', [
            'payment_order_id' => $order->id,
            'event_type' => 'payout.destination_held',
        ]);
    }

    public function test_destination_added_after_collection_forces_a_hold(): void
    {
        $order = $this->readyOrder();
        $account = $order->beneficiary->bankAccounts()->where('is_primary', true)->firstOrFail();

        $account->forceFill(['created_at' => now()->addMinute()])->save();

        try {
            app(PayoutService::class)->initiate($order->settlement->fresh());
            $this->fail('Expected a destination added after collection to be held.');
        } catch (RiskHoldException) {
            // Expected.
        }

        $assessment = PayoutDestinationAssessment::query()->where('payment_order_id', $order->id)->latest('id')->firstOrFail();

        $this->assertContains('Payout destination was created after the collection.', (array) $assessment->triggered_rules);
        $this->assertSame(SettlementStatus::OnHold, $order->settlement->refresh()->status);
    }

    public function test_payout_cooloff_period_holds_settlement(): void
    {
        config(['payout_intelligence.thresholds.payout_cooloff_hours' => 24]);

        $order = $this->readyOrder();

        try {
            app(PayoutService::class)->initiate($order->settlement->fresh());
            $this->fail('Expected the payout cooling-off period to hold the payout.');
        } catch (RiskHoldException) {
            // Expected.
        }

        $this->assertSame(SettlementStatus::OnHold, $order->settlement->refresh()->status);
        $this->assertStringContainsString('cooling-off', (string) $order->refresh()->activeSettlementHold()?->hold_reason);
    }

    public function test_low_risk_destination_is_assessed_and_released_to_the_provider(): void
    {
        $order = $this->readyOrder();

        $payout = app(PayoutService::class)->initiate($order->settlement->fresh());

        $this->assertNotNull($payout->id);
        $this->assertDatabaseHas('payout_destination_assessments', [
            'payment_order_id' => $order->id,
            'risk_level' => 'elevated',
        ]);
        $this->assertNotSame(SettlementStatus::OnHold, $order->settlement->refresh()->status);
    }

    public function test_compliance_approval_releases_destination_hold_and_allows_payout(): void
    {
        $order = $this->readyOrder();

        $order->beneficiary->update([
            'full_name' => 'Test Creator',
            'account_name' => 'Unrelated Mule Ventures Ltd',
        ]);

        try {
            app(PayoutService::class)->initiate($order->settlement->fresh());
            $this->fail('Expected the payout destination hold to block the payout.');
        } catch (RiskHoldException) {
            // Expected.
        }

        $assessment = PayoutDestinationAssessment::query()->where('payment_order_id', $order->id)->latest('id')->firstOrFail();
        $hold = $order->refresh()->activeSettlementHold();
        $this->assertNotNull($hold);

        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.payout-destinations.approve', $assessment), [
                'note' => 'Destination name mismatch explained and verified by compliance.',
            ])
            ->assertRedirect();

        $this->assertSame('approved', $assessment->refresh()->review_status);
        $this->assertSame('released', $hold->refresh()->hold_status);
        $this->assertNull($order->refresh()->activeSettlementHold());

        $payout = app(PayoutService::class)->initiate($order->settlement->fresh());

        $this->assertNotNull($payout->id);
        $this->assertNotSame(SettlementStatus::OnHold, $order->settlement->refresh()->status);
    }

    public function test_admin_can_view_payout_and_device_intelligence_pages(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.payout-destinations'))
            ->assertOk()
            ->assertSee('Payout destinations');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.device-intelligence'))
            ->assertOk()
            ->assertSee('Device and behaviour');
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
            'provider_transaction_id' => 'txn_destination_'.$order->id,
            'amount_minor' => 10_000_000,
            'amount' => '100000.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'received',
            'paid_at' => now(),
        ]);
        app(SettlementService::class)->prepare($order);

        return $order->refresh()->load('settlement', 'beneficiary');
    }
}
