<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\AdminUser;
use App\Services\Risk\FraudRiskService;
use App\Services\Risk\FraudWatchlistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class FraudWatchlistTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_confirming_fraud_propagates_linked_identities_and_blocks_re_registration(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $order = $this->createNaraOrder(accountNumber: '3030303030', email: 'fraud@example.com')->order;
        $deviceHash = hash('sha256', 'watchlist-device');

        $newOrder = $this->createNaraOrder(accountNumber: '4040404040', email: 'new-identity@example.com', phone: '+2348099999999')->order;

        $order->update([
            'device_hash' => $deviceHash,
            'status' => OrderStatus::Paid->value,
            'paid_at' => now(),
        ]);

        $entry = app(FraudWatchlistService::class)->confirm(
            $order->refresh()->beneficiary,
            $admin,
            'Confirmed scam and mule account.',
        );

        $this->assertSame('active', $entry->status);
        $this->assertSame('suspended', $order->beneficiary->refresh()->status);
        $this->assertNotNull($order->refresh()->activeSettlementHold());

        $this->assertDatabaseHas('blocked_identities', [
            'type' => 'device',
            'value_hash' => $deviceHash,
            'active' => true,
        ]);

        $this->assertDatabaseHas('fraud_watchlist_identities', [
            'fraud_watchlist_entry_id' => $entry->id,
            'type' => 'bank_account',
            'value_hash' => $order->beneficiary->account_number_hash,
        ]);

        $newOrder->update([
            'device_hash' => $deviceHash,
            'metadata' => array_merge((array) $newOrder->metadata, ['ip' => '198.51.100.55']),
        ]);

        app(FraudRiskService::class)->assessOrder($newOrder->refresh());

        $newOrder->refresh();

        $this->assertSame('blocked', $newOrder->risk_status);
        $this->assertStringContainsString('Confirmed-fraud watchlist match (device).', (string) $newOrder->risk_reason);
    }

    public function test_confirming_fraud_from_the_admin_page_creates_a_watchlist_entry(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();
        $order = $this->createNaraOrder(accountNumber: '5050505050', email: 'watch@example.com')->order;

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.watchlist.store'), [
                'beneficiary_id' => $order->beneficiary_id,
                'reason' => 'Confirmed fraud from admin page.',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('fraud_watchlist_entries', 1);
        $this->assertSame('suspended', $order->beneficiary->refresh()->status);
    }

    public function test_admin_can_clear_a_watchlist_entry(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();
        $order = $this->createNaraOrder(accountNumber: '6060606060', email: 'clear@example.com')->order;

        $entry = app(FraudWatchlistService::class)->confirm($order->beneficiary, $admin, 'Initial confirmation.');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.watchlist.clear', $entry), [
                'reason' => 'False positive after review.',
            ])
            ->assertRedirect();

        $this->assertSame('cleared', $entry->refresh()->status);
        $this->assertSame('False positive after review.', $entry->clear_reason);
    }

    public function test_admin_watchlist_page_renders(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.watchlist'))
            ->assertOk()
            ->assertSee('Fraud watchlist')
            ->assertSee('Confirm a beneficiary as fraud');
    }
}
