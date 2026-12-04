<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\DualApproval;
use App\Models\PaymentRecovery;
use App\Services\Settlements\LedgerIntegrityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PaymentRecoveryTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_unmatched_provider_collection_creates_a_recovery_record(): void
    {
        $this->sendSandboxCollectionWebhook([
            'order_reference' => 'NARA-UNKNOWN-RECOVERY-1',
            'transaction_id' => 'txn-recovery-1',
            'amount_minor' => 25_000,
            'currency' => 'NGN',
        ])->assertOk();

        $recovery = PaymentRecovery::query()->firstOrFail();

        $this->assertSame('unmatched', $recovery->status);
        $this->assertSame(25_000, $recovery->amount_minor);
        $this->assertSame('txn-recovery-1', $recovery->provider_transaction_id);

        $this->assertDatabaseHas('financial_ledger', [
            'credit_account' => 'suspense_unmatched_collections',
            'debit_minor' => 25_000,
            'credit_minor' => 25_000,
            'currency' => 'NGN',
        ]);

        $this->assertTrue(app(LedgerIntegrityService::class)->verify()['valid']);
    }

    public function test_admin_can_investigate_and_resolve_a_recovery(): void
    {
        $this->sendSandboxCollectionWebhook([
            'order_reference' => 'NARA-UNKNOWN-RECOVERY-2',
            'transaction_id' => 'txn-recovery-2',
        ])->assertOk();

        $recovery = PaymentRecovery::query()->firstOrFail();
        $admin = AdminUser::query()->where('role', 'finance')->first()
            ?? AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.recoveries.index'))
            ->assertOk()
            ->assertSee('Payment recovery')
            ->assertSee('txn-recovery-2');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.recoveries.update', $recovery), [
                'status' => 'investigating',
                'notes' => 'Contacted the payer bank.',
            ])
            ->assertRedirect();

        $this->assertSame('investigating', $recovery->refresh()->status);
        $this->assertSame('Contacted the payer bank.', $recovery->notes);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.recoveries.update', $recovery), [
                'status' => 'resolved',
                'notes' => 'Refunded manually.',
            ])
            ->assertRedirect();

        $this->assertSame('resolved', $recovery->refresh()->status);
        $this->assertNotNull($recovery->resolved_at);

        $this->assertDatabaseHas('financial_ledger', [
            'debit_account' => 'suspense_unmatched_collections',
            'credit_account' => 'unclaimed_funds_payable',
            'transaction_reference' => 'RECOVERY:'.$recovery->id,
        ]);
    }

    public function test_payment_to_an_expired_order_enters_recovery_without_settlement(): void
    {
        $order = $this->createNaraOrder(amount: '50000')->order;
        $order->update(['payment_expires_at' => now()->subMinute()]);

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'transaction_id' => 'txn-late-recovery-1',
            'amount_minor' => 5_000_000,
            'currency' => 'NGN',
        ])->assertOk();

        $recovery = PaymentRecovery::query()->where('payment_order_id', $order->id)->firstOrFail();

        $this->assertSame('unmatched', $recovery->status);
        $this->assertSame('txn-late-recovery-1', $recovery->provider_transaction_id);
        $this->assertNull($order->refresh()->settlement);
        $this->assertDatabaseHas('financial_ledger', [
            'transaction_reference' => 'UNMATCHED:sandbox:txn-late-recovery-1',
            'credit_account' => 'suspense_unmatched_collections',
        ]);
    }

    public function test_compliance_can_view_but_not_move_recovery_funds(): void
    {
        $this->sendSandboxCollectionWebhook([
            'order_reference' => 'NARA-UNKNOWN-RECOVERY-3',
            'transaction_id' => 'txn-recovery-3',
        ])->assertOk();

        $recovery = PaymentRecovery::query()->firstOrFail();
        $compliance = AdminUser::query()->where('role', 'compliance')->first()
            ?? AdminUser::create([
                'name' => 'Compliance Officer',
                'email' => 'compliance-recovery@usenara.ng',
                'password' => 'StrongPassword!1',
                'role' => 'compliance',
                'is_active' => true,
            ]);

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.recoveries.index'))
            ->assertOk();

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.recoveries.update', $recovery), [
                'status' => 'resolved',
                'notes' => 'Compliance must not move money.',
            ])
            ->assertForbidden();

        $this->assertSame('unmatched', $recovery->refresh()->status);
    }

    public function test_high_value_recovery_requires_a_different_approver(): void
    {
        $this->sendSandboxCollectionWebhook([
            'order_reference' => 'NARA-HIGH-RECOVERY-1',
            'transaction_id' => 'txn-high-recovery-1',
            'amount_minor' => 500_000_000,
            'currency' => 'NGN',
        ])->assertOk();

        $recovery = PaymentRecovery::query()->firstOrFail();
        $requester = AdminUser::query()->where('role', 'super_admin')->firstOrFail();
        $approver = AdminUser::query()->create([
            'name' => 'Recovery Approver',
            'email' => 'recovery-approver@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => 'finance',
            'is_active' => true,
        ]);

        $this->actingAs($requester, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.recoveries.update', $recovery), [
                'status' => 'resolved',
                'notes' => 'High-value recovery requires dual approval.',
            ])
            ->assertRedirect();

        $approval = DualApproval::query()->where('action', 'recovery_resolution')->firstOrFail();
        $this->assertSame('unmatched', $recovery->refresh()->status);

        $this->actingAs($approver, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.approvals.approve', $approval))
            ->assertRedirect();

        $this->assertSame('resolved', $recovery->refresh()->status);
        $this->assertSame('approved', $approval->refresh()->status);
        $this->assertDatabaseHas('financial_ledger', [
            'transaction_reference' => 'RECOVERY:'.$recovery->id,
            'credit_account' => 'unclaimed_funds_payable',
        ]);
    }
}
