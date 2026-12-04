<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\VirtualAccount;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class LifecycleKeepAliveTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_expired_order_can_be_kept_alive_with_a_new_account(): void
    {
        $order = $this->createNaraOrder()->order;
        $oldAccountNumber = $order->virtualAccount->accountNumber();

        app(OrderService::class)->expire($order);

        $extended = app(OrderService::class)->extend($order->refresh(), 24);

        $this->assertSame(OrderStatus::AwaitingPayment, $extended->status);
        $this->assertNotNull($extended->payment_expires_at);
        $this->assertGreaterThan(now(), $extended->payment_expires_at);
        $this->assertSame(1, $extended->extension_count);

        $newAccountNumber = $extended->virtualAccount->accountNumber();
        $this->assertSame($oldAccountNumber, $newAccountNumber);

        // same account reactivated
        $account = VirtualAccount::query()
            ->where('account_number_fingerprint', VirtualAccount::fingerprintFor('sandbox', 'NGN', $oldAccountNumber))
            ->first();
        $this->assertNotNull($account);
        $this->assertFalse($account->isRetired());
        $this->assertTrue($account->expires_at->isFuture());
    }

    public function test_expired_order_archives_after_grace_period(): void
    {
        $order = $this->createNaraOrder()->order;
        app(OrderService::class)->expire($order);

        // simulate notice sent 8 days ago
        $order->refresh()->update([
            'expiry_notice_sent_at' => now()->subDays(8),
            'payment_expires_at' => now()->subDays(8),
        ]);

        $archived = app(OrderService::class)->archive($order->refresh());
        $this->assertTrue($archived);
        $this->assertNotNull($order->refresh()->archived_at);
    }
}
