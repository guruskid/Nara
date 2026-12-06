<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\NotificationLog;
use App\Models\PaymentOrder;
use App\Models\VirtualAccount;
use App\Services\Orders\OrderService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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

    public function test_expired_order_can_be_kept_alive_with_the_same_account(): void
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

    public function test_re_expiry_sends_a_fresh_keep_alive_email_after_each_extension(): void
    {
        Notification::fake();

        $order = $this->createNaraOrder()->order;
        $order->update(['payment_expires_at' => now()->subMinutes(120)]);

        $this->artisan('nara:expire-orders')->assertSuccessful();

        $order->refresh();
        $this->assertSame(OrderStatus::Expired, $order->status);
        $this->assertSame(1, $this->sentExpiryEmails($order));

        app(OrderService::class)->extend($order, 24);
        $order->refresh()->update(['payment_expires_at' => now()->subMinutes(60)]);

        $this->artisan('nara:expire-orders')->assertSuccessful();

        $this->assertSame(OrderStatus::Expired, $order->refresh()->status);
        $this->assertSame(2, $this->sentExpiryEmails($order));
    }

    private function sentExpiryEmails(PaymentOrder $order): int
    {
        return NotificationLog::query()
            ->where('payment_order_id', $order->id)
            ->where('template', 'order_expired_keep_alive')
            ->where('channel', 'email')
            ->where('status', 'sent')
            ->count();
    }

    public function test_expired_order_keeps_account_open_during_grace_period(): void
    {
        $order = $this->createNaraOrder()->order;
        $account = $order->virtualAccount;

        app(OrderService::class)->expire($order);

        $account->refresh();

        $this->assertSame(OrderStatus::Expired, $order->refresh()->status);
        $this->assertSame('active', $account->status);
        $this->assertNull($account->retired_at);
        $this->assertTrue($account->expires_at->isFuture());

        $this->artisan('nara:audit-virtual-accounts')->assertSuccessful();
    }

    public function test_permanent_email_failure_stops_expiry_notice_retries(): void
    {
        $order = $this->createNaraOrder()->order;
        app(OrderService::class)->expire($order);
        $order->refresh();

        NotificationLog::create([
            'payment_order_id' => $order->id,
            'channel' => 'email',
            'recipient' => 'creator@example.com',
            'template' => 'order_expired_keep_alive',
            'status' => 'failed',
            'payload' => ['expires_at' => $order->payment_expires_at->format('j M Y, g:ia')],
            'error' => 'Expected response code "250/251/252" but got code "550", with message "550 No Such User Here".',
            'created_at' => now(),
        ]);

        $this->artisan('nara:expiry-notices')->assertSuccessful();

        $this->assertNotNull($order->refresh()->expiry_notice_sent_at);
    }

    public function test_expiry_reminder_skips_permanent_delivery_failures(): void
    {
        $order = $this->createNaraOrder()->order;
        $order->update(['payment_expires_at' => now()->addMinutes(10)]);

        NotificationLog::create([
            'payment_order_id' => $order->id,
            'channel' => 'email',
            'recipient' => 'creator@example.com',
            'template' => 'order_expiring',
            'status' => 'failed',
            'payload' => ['expires_at' => $order->payment_expires_at->format('j M Y, g:ia')],
            'error' => 'Expected response code "250/251/252" but got code "550", with message "550 No Such User Here".',
            'created_at' => now(),
        ]);

        $this->artisan('nara:expiry-reminders')->assertSuccessful();

        $this->assertNotNull($order->refresh()->expiry_reminder_sent_at);
        $this->assertSame(0, NotificationLog::query()
            ->where('payment_order_id', $order->id)
            ->where('template', 'order_expiring')
            ->where('status', 'sent')
            ->count());
    }

    public function test_expiry_notice_marks_timestamp_when_extensions_are_exhausted(): void
    {
        $order = $this->createNaraOrder()->order;
        app(OrderService::class)->expire($order);
        $order->refresh()->update([
            'extension_count' => app(SettingService::class)->maxExtensions(),
            'expiry_notice_sent_at' => null,
            'payment_expires_at' => now()->subMinutes(5),
        ]);

        $this->artisan('nara:expiry-notices')->assertSuccessful();

        $this->assertNotNull($order->refresh()->expiry_notice_sent_at);
        $this->assertDatabaseHas('notifications', [
            'payment_order_id' => $order->id,
            'template' => 'order_expired',
            'status' => 'sent',
        ]);
    }

    public function test_expired_order_hides_the_account_until_it_is_kept_alive(): void
    {
        $result = $this->createNaraOrder();
        $order = $result->order;
        $accountNumber = $order->virtualAccount->accountNumber();

        app(OrderService::class)->expire($order);
        $order->refresh();

        $this->get(route('orders.show', ['token' => $result->managementToken]))
            ->assertOk()
            ->assertSee('Temporary receiving account paused')
            ->assertDontSee($accountNumber);

        app(OrderService::class)->extend($order, 24);

        $this->get(route('orders.show', ['token' => $result->managementToken]))
            ->assertOk()
            ->assertSee($accountNumber);
    }

    public function test_expiry_email_tells_creator_the_same_account_is_reused(): void
    {
        $order = $this->createNaraOrder()->order;
        app(OrderService::class)->expire($order);
        $order->refresh();

        $html = view('emails.order-notification', [
            'subject' => 'Your NARA payment request expired',
            'template' => 'order_expired_keep_alive',
            'order' => $order,
            'data' => [
                'expires_at' => $order->payment_expires_at->format('j M Y, g:ia'),
                'grace_days' => 7,
                'grace_minutes' => 10080,
                'keep_alive_url' => $order->keepAliveUrl(),
            ],
        ])->render();

        $this->assertStringContainsString('existing account number stays valid', $html);
        $this->assertStringNotContainsString('fresh temporary account', $html);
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
