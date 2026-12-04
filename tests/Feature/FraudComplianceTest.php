<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Jobs\ProcessSuccessfulPayment;
use App\Models\AdminUser;
use App\Models\BlockedIdentity;
use App\Models\ComplianceCase;
use App\Models\ComplianceScreening;
use App\Models\DualApproval;
use App\Models\PaymentOrder;
use App\Models\RiskAlert;
use App\Models\SettlementHold;
use App\Services\Orders\OrderService;
use App\Services\Risk\ApprovalService;
use App\Services\Risk\FraudRiskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class FraudComplianceTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_blocked_identity_prevents_order_creation(): void
    {
        BlockedIdentity::query()->create([
            'type' => 'email',
            'value_hash' => hash('sha256', 'blocked@example.com'),
            'reason' => 'Confirmed fraud',
            'active' => true,
        ]);

        $this->expectException(ValidationException::class);

        try {
            app(OrderService::class)->create([
                'collection_currency' => 'NGN',
                'settlement_currency' => 'NGN',
                'amount' => '1000',
                'expiry_minutes' => 60,
                'creator_name' => 'Blocked User',
                'creator_email' => 'blocked@example.com',
                'bank_code' => '058',
                'account_number' => '9393939393',
                'terms_accepted' => true,
            ]);
        } finally {
            $order = PaymentOrder::query()->latest('id')->first();
            $this->assertNotNull($order);
            $this->assertSame('blocked', $order->risk_status);
            $this->assertSame('cancelled', $order->status->value);
        }
    }

    public function test_high_value_order_creates_a_risk_hold_alert(): void
    {
        $order = app(OrderService::class)->create([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '10000000',
            'expiry_minutes' => 60,
            'creator_name' => 'High Value',
            'creator_email' => 'high@example.com',
            'bank_code' => '058',
            'account_number' => '9494949494',
            'terms_accepted' => true,
        ])->order;

        $this->assertSame('hold', $order->refresh()->risk_status);
        $this->assertDatabaseHas('risk_alerts', [
            'payment_order_id' => $order->id,
            'type' => 'order_assessment',
            'status' => 'open',
        ]);
    }

    public function test_admin_risk_pages_render(): void
    {
        $admin = $this->superAdmin();

        foreach ([
            'admin.risk.index',
            'admin.risk.alerts',
            'admin.risk.blocklist',
            'admin.risk.cases',
            'admin.risk.screenings',
            'admin.risk.network',
            'admin.risk.approvals',
        ] as $route) {
            $this->actingAs($admin, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertOk();
        }
    }

    public function test_risk_dashboard_renders_formatted_funds_held(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;

        SettlementHold::query()->create([
            'payment_order_id' => $order->id,
            'beneficiary_id' => $order->beneficiary_id,
            'amount_minor' => 12_345,
            'currency' => 'NGN',
            'hold_reason' => 'Test hold',
            'hold_status' => 'active',
        ]);

        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.index'))
            ->assertOk()
            ->assertSee('Funds held (NGN)')
            ->assertSee('123.45');
    }

    public function test_dual_approval_must_be_approved_by_a_different_admin(): void
    {
        $requester = $this->superAdmin();
        $finance = AdminUser::query()->create([
            'name' => 'Finance Approver',
            'email' => 'finance-approver@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Finance->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $order = $this->createNaraOrder(amount: '1000')->order;

        $hold = SettlementHold::query()->create([
            'payment_order_id' => $order->id,
            'beneficiary_id' => $order->beneficiary_id,
            'amount_minor' => 12_345,
            'currency' => 'NGN',
            'hold_reason' => 'Test dual approval hold',
            'hold_status' => 'active',
        ]);

        $approval = DualApproval::query()->create([
            'action' => 'release_hold',
            'subject_type' => SettlementHold::class,
            'subject_id' => $hold->id,
            'payload' => ['hold_id' => $hold->id, 'reason' => 'Release after review.'],
            'status' => 'pending',
            'requested_by_admin_id' => $requester->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($requester, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.approvals'))
            ->assertOk()
            ->assertSee('You requested this')
            ->assertDontSee('Approve</button>', false);

        $this->actingAs($finance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.approvals'))
            ->assertOk()
            ->assertSee('Approve</button>', false);

        $this->actingAs($requester, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.approvals.approve', $approval))
            ->assertSessionHasErrors('approval');

        $this->assertSame('pending', $approval->refresh()->status);
        $this->assertSame('active', $hold->refresh()->hold_status);

        $this->actingAs($finance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.approvals.approve', $approval))
            ->assertRedirect();

        $this->assertSame('approved', $approval->refresh()->status);
        $this->assertSame('released', $hold->refresh()->hold_status);
    }

    public function test_fraud_assurance_page_renders(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.assurance'))
            ->assertOk()
            ->assertSee('Fraud assurance')
            ->assertSee('Audit-chain integrity');
    }

    public function test_case_management_tracks_sla_recovery_and_referrals(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.cases.store'), [
                'type' => 'fraud',
                'severity' => 'critical',
                'summary' => 'Critical fraud case',
                'narrative' => 'Investigation opened.',
            ])
            ->assertRedirect();

        $case = ComplianceCase::query()->firstOrFail();

        $this->assertSame($admin->id, $case->owner_admin_id);
        $this->assertNotNull($case->sla_due_at);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.risk.cases.update', $case), [
                'status' => 'investigating',
                'severity' => 'high',
                'narrative' => 'Referred to law enforcement.',
                'referral_status' => 'referred',
                'recovery_amount' => '125000.50',
                'victim_contacted' => '1',
                'post_incident_notes' => 'Controls reviewed.',
            ])
            ->assertRedirect();

        $case->refresh();

        $this->assertSame('referred', $case->referral_status);
        $this->assertSame(12_500_050, $case->recovery_amount_minor);
        $this->assertNotNull($case->victim_contacted_at);
        $this->assertSame('Controls reviewed.', $case->post_incident_notes);
    }

    public function test_admin_can_clear_a_risk_alert(): void
    {
        $order = $this->createNaraOrder()->order;
        $order->update(['risk_status' => 'hold', 'risk_score' => 80, 'requires_review' => true]);

        $alert = RiskAlert::query()->create([
            'payment_order_id' => $order->id,
            'type' => 'order_assessment',
            'severity' => 'high',
            'status' => 'open',
            'score' => 80,
            'reasons' => ['Test hold'],
        ]);

        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.alerts.resolve', $alert), [
                'action' => 'clear',
                'note' => 'Reviewed and cleared',
            ])
            ->assertRedirect();

        $this->assertSame('clear', $order->refresh()->risk_status);
        $this->assertSame('resolved', $alert->refresh()->status);
    }

    public function test_clearing_risk_on_a_paid_order_restarts_settlement(): void
    {
        Queue::fake();

        $order = $this->createNaraOrder()->order;
        $order->update([
            'status' => 'paid',
            'paid_at' => now(),
            'risk_status' => 'review',
            'risk_score' => 55,
            'requires_review' => true,
        ]);

        app(FraudRiskService::class)->clear($order, 'Reviewed and cleared.');

        Queue::assertPushed(ProcessSuccessfulPayment::class, function (ProcessSuccessfulPayment $job) use ($order): bool {
            return $job->orderId === $order->id;
        });
    }

    public function test_admin_can_manage_blocklist_cases_and_screenings(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.blocklist.store'), [
                'type' => 'email',
                'value' => 'fraud@example.com',
                'label' => 'Known fraud',
                'reason' => 'Confirmed abuse',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('blocked_identities', [
            'type' => 'email',
            'value_hash' => hash('sha256', 'fraud@example.com'),
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.cases.store'), [
                'type' => 'fraud',
                'severity' => 'high',
                'summary' => 'Test case',
                'narrative' => 'Testing case workflow',
            ])
            ->assertRedirect();

        $case = ComplianceCase::query()->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.cases.file', $case), [
                'filing_reference' => 'NFIU-TEST-1',
            ])
            ->assertRedirect();

        $this->assertSame('filed', $case->refresh()->status);
        $this->assertSame('NFIU-TEST-1', $case->filing_reference);

        $screening = ComplianceScreening::query()->create([
            'subject_type' => 'payment_order',
            'subject_id' => 1,
            'subject_name' => 'Test Subject',
            'provider' => 'manual',
            'status' => 'unscreened',
            'match_count' => 0,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.risk.screenings.update', $screening), [
                'status' => 'clear',
                'notes' => 'Manually checked',
            ])
            ->assertRedirect();

        $this->assertSame('clear', $screening->refresh()->status);
    }

    public function test_shared_device_network_signal_creates_a_review_alert(): void
    {
        config(['network.thresholds.shared_device_accounts' => 2]);

        $first = $this->createNaraOrder(accountNumber: '7788990011')->order;
        $second = $this->createNaraOrder(accountNumber: '8899001122')->order;

        $first->update(['device_hash' => hash('sha256', 'shared-device')]);
        $second->update(['device_hash' => hash('sha256', 'shared-device')]);

        app(FraudRiskService::class)->assessOrder($second->refresh());

        $this->assertContains($second->refresh()->risk_status, ['review', 'hold']);
        $this->assertDatabaseHas('risk_alerts', [
            'payment_order_id' => $second->id,
            'type' => 'order_assessment',
        ]);
    }

    public function test_dual_approval_requires_a_different_administrator(): void
    {
        $requester = $this->superAdmin();
        $approver = AdminUser::query()->create([
            'name' => 'Second Admin',
            'email' => 'second-admin@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $order = $this->createNaraOrder()->order;

        $approval = app(ApprovalService::class)->request('refund', $order, [
            'order_id' => $order->id,
            'amount_minor' => 1000,
            'currency' => 'NGN',
            'reason' => 'Test',
        ], $requester);

        $this->assertTrue(app(ApprovalService::class)->requiresApproval(500000000));
        $this->assertFalse(app(ApprovalService::class)->requiresApproval(1000));

        $this->expectException(ValidationException::class);
        app(ApprovalService::class)->reject($approval, $requester, 'Self rejection');
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
