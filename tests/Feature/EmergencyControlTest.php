<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\RiskHoldException;
use App\Models\AdminUser;
use App\Models\EmergencyControl;
use App\Models\PaymentOrder;
use App\Services\Settlements\PayoutService;
use App\Services\Settlements\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class EmergencyControlTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_super_admin_can_pause_new_orders(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.emergency.index'))
            ->assertOk()
            ->assertSee('Emergency controls')
            ->assertSee('Pause new payment requests');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.emergency.update'), [
                'key' => 'pause_new_orders',
                'enabled' => '1',
                'reason' => 'Suspected fraud wave.',
            ])
            ->assertRedirect();

        $this->assertTrue(EmergencyControl::query()->where('key', 'pause_new_orders')->value('enabled'));

        $this->expectException(ValidationException::class);
        $this->createNaraOrder(amount: '1000');
    }

    public function test_paused_payouts_place_a_hold(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        EmergencyControl::query()->create([
            'key' => 'pause_payouts',
            'enabled' => true,
            'reason' => 'Provider outage.',
            'updated_by_admin_id' => $admin->id,
        ]);

        $order = $this->readyOrder();

        try {
            app(PayoutService::class)->initiate($order->settlement->fresh());
            $this->fail('Expected paused payouts to block the payout.');
        } catch (RiskHoldException) {
            // Expected.
        }

        $this->assertStringContainsString('payouts are paused', (string) $order->refresh()->activeSettlementHold()?->hold_reason);
    }

    public function test_super_admin_can_pause_a_specific_currency(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.emergency.update'), [
                'key' => 'pause_currency_NGN',
                'enabled' => '1',
                'reason' => 'NGN provider incident.',
            ])
            ->assertRedirect();

        $this->expectException(ValidationException::class);
        $this->createNaraOrder(amount: '1000');
    }

    public function test_non_super_admin_cannot_change_emergency_controls(): void
    {
        $finance = AdminUser::query()->where('role', 'finance')->first()
            ?? AdminUser::create([
                'name' => 'Finance Operator',
                'email' => 'finance-emergency@usenara.ng',
                'password' => 'StrongPassword!1',
                'role' => 'finance',
                'is_active' => true,
            ]);

        $this->actingAs($finance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.emergency.update'), [
                'key' => 'pause_payouts',
                'enabled' => '1',
                'reason' => 'Not allowed.',
            ])
            ->assertForbidden();
    }

    private function readyOrder(): PaymentOrder
    {
        $order = $this->createNaraOrder(amount: '1000')->order;
        $order->update(['status' => OrderStatus::Paid->value, 'paid_at' => now()]);
        $order->collections()->create([
            'provider' => 'sandbox',
            'provider_transaction_id' => 'txn_emergency_'.$order->id,
            'amount_minor' => 100_000,
            'amount' => '1000.00',
            'currency' => 'NGN',
            'transaction_reference' => $order->public_reference,
            'status' => 'received',
            'paid_at' => now(),
        ]);
        app(SettlementService::class)->prepare($order);

        return $order->refresh()->load('settlement', 'beneficiary');
    }
}
