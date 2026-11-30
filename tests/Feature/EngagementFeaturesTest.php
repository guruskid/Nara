<?php

namespace Tests\Feature;

use App\Mail\PayerReceipt;
use App\Models\PaymentOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class EngagementFeaturesTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
    }

    public function test_payer_can_save_email_and_receives_receipt_after_payment(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->post(route('pay.receipt.email', ['token' => $order->publicToken()]), [
            'email' => 'payer@example.com',
        ])->assertRedirect()->assertSessionHas('payer_receipt');

        $this->assertSame('payer@example.com', $order->refresh()->payerEmail());

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 10_000_000,
        ])->assertOk();

        Mail::assertSent(PayerReceipt::class);
    }

    public function test_payer_receipt_rejects_disposable_email(): void
    {
        $order = $this->createNaraOrder()->order;

        $this->from(route('pay.show', ['token' => $order->publicToken()]))
            ->post(route('pay.receipt.email', ['token' => $order->publicToken()]), [
                'email' => 'payer@temp-mail.org',
            ])
            ->assertRedirect(route('pay.show', ['token' => $order->publicToken()]))
            ->assertSessionHasErrors('email');

        $this->assertNull($order->refresh()->payerEmail());
    }

    public function test_order_can_be_duplicated_from_management_page(): void
    {
        $result = $this->createNaraOrder();
        $original = $result->order;

        $this->post(route('orders.duplicate', ['token' => $result->managementToken]))
            ->assertRedirect();

        $this->assertSame(2, PaymentOrder::query()->count());
        $this->assertSame(10_000_000, PaymentOrder::query()->latest('id')->first()->collection_amount_minor);
    }

    public function test_expiry_reminder_is_sent_once(): void
    {
        $order = $this->createNaraOrder()->order;
        $order->update(['payment_expires_at' => now()->addMinutes(10)]);

        $this->artisan('nara:expiry-reminders')->assertSuccessful();
        $this->artisan('nara:expiry-reminders')->assertSuccessful();

        $this->assertDatabaseHas('notifications', [
            'payment_order_id' => $order->id,
            'template' => 'order_expiring',
            'status' => 'sent',
        ]);

        $this->assertNotNull($order->refresh()->expiry_reminder_sent_at);
    }
}
