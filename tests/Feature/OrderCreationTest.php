<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Mail\CreatorEmailOtp;
use App\Models\Beneficiary;
use App\Models\PaymentOrder;
use App\Models\VirtualAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class OrderCreationTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_ngn_order_is_created_with_virtual_account_commission_and_secure_tokens(): void
    {
        $result = $this->createNaraOrder();

        $order = $result->order;

        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertSame(Currency::NGN, $order->collection_currency);
        $this->assertSame(10_000_000, $order->collection_amount_minor);
        $this->assertSame(200_000, $order->commission_amount_minor);
        $this->assertSame(9_800_000, $order->net_settlement_amount_minor);
        $this->assertInstanceOf(VirtualAccount::class, $order->virtualAccount);
        $this->assertSame(10, strlen($order->virtualAccount->accountNumber()));
        $this->assertNotSame($result->managementToken, $order->secure_token_hash);
        $this->assertSame(hash('sha256', $result->managementToken), $order->secure_token_hash);
        $this->assertSame(hash('sha256', $result->publicToken), $order->public_token_hash);
        $this->assertSame(0, Beneficiary::query()->where('verification_status', 'unverified')->count());
    }

    public function test_order_wizard_completes_end_to_end(): void
    {
        $this->get(route('create.start'))->assertOk();

        $this->post(route('create.currency.store'), ['collection_currency' => 'NGN'])
            ->assertRedirect(route('create.amount'));

        $this->post(route('create.amount.store'), [
            'amount' => '50000',
            'expiry_minutes' => 60,
        ])->assertRedirect(route('create.beneficiary'));

        Mail::fake();

        $this->post(route('create.beneficiary.verify'), [
            'bank_code' => '058',
            'account_number' => '0123456789',
            'creator_name' => 'Robert Test',
            'creator_email' => 'robert@example.com',
        ])->assertRedirect(route('create.verify-email'));

        $this->post(route('create.verify-email.send'))->assertRedirect();

        $code = null;
        Mail::assertQueued(CreatorEmailOtp::class, function (CreatorEmailOtp $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->post(route('create.verify-email.verify'), ['code' => $code])
            ->assertRedirect(route('create.review'));

        $this->get(route('create.review'))->assertOk()->assertSee('Estimated payout');

        $response = $this->post(route('orders.store'), ['terms_accepted' => '1']);
        $response->assertRedirect();

        $order = PaymentOrder::query()->firstOrFail();
        $this->assertNotNull($order->creator_email_verified_at);
        $this->assertStringContainsString('/order/', (string) $response->headers->get('Location'));
        $this->get(route('orders.show', ['token' => basename(parse_url((string) $response->headers->get('Location'), PHP_URL_PATH))]))
            ->assertOk()
            ->assertSee($order->public_reference);
    }

    public function test_invalid_account_number_is_rejected_during_verification(): void
    {
        $this->post(route('create.currency.store'), ['collection_currency' => 'NGN']);
        $this->post(route('create.amount.store'), ['amount' => '1000', 'expiry_minutes' => 60]);

        $this->from(route('create.beneficiary'))->post(route('create.beneficiary.verify'), [
            'bank_code' => '058',
            'account_number' => '0000000000',
            'creator_name' => 'Robert Test',
            'creator_email' => 'robert@example.com',
        ])->assertRedirect(route('create.beneficiary'))
            ->assertSessionHasErrors('account_number');

        $this->assertSame(0, Beneficiary::query()->count());
    }

    public function test_inline_bank_check_returns_bank_and_account_name(): void
    {
        $this->post(route('create.currency.store'), ['collection_currency' => 'NGN']);
        $this->post(route('create.amount.store'), ['amount' => '1000', 'expiry_minutes' => 60]);

        $this->postJson(route('create.beneficiary.validate'), [
            'bank_code' => '058',
            'account_number' => '0123456789',
        ])->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('bank_name', 'Guaranty Trust Bank')
            ->assertJsonStructure(['account_name']);
    }

    public function test_inline_bank_check_rejects_invalid_account(): void
    {
        $this->post(route('create.currency.store'), ['collection_currency' => 'NGN']);
        $this->post(route('create.amount.store'), ['amount' => '1000', 'expiry_minutes' => 60]);

        $this->postJson(route('create.beneficiary.validate'), [
            'bank_code' => '058',
            'account_number' => '0000000000',
        ])->assertStatus(422)
            ->assertJsonPath('verified', false);
    }

    public function test_amounts_outside_configured_limits_are_rejected(): void
    {
        $this->post(route('create.currency.store'), ['collection_currency' => 'NGN']);

        $this->post(route('create.amount.store'), ['amount' => '10', 'expiry_minutes' => 60])
            ->assertSessionHasErrors('amount');
    }

    public function test_usd_order_uses_an_executable_quote_for_estimate(): void
    {
        $result = $this->createNaraOrder(Currency::USD, '200', accountNumber: '9876543210');

        $order = $result->order;

        $this->assertSame(Currency::USD, $order->collection_currency);
        $this->assertSame(Currency::NGN, $order->settlement_currency);
        $this->assertSame(30_000_000, $order->commission_snapshot['gross_minor']);
        $this->assertSame(450_000, $order->commission_amount_minor);
        $this->assertSame(150_000, $order->provider_fee_minor);
        $this->assertSame(29_400_000, $order->net_settlement_amount_minor);
        $this->assertSame('1500.000000000000', $order->exchange_rate);
    }

    public function test_management_page_rejects_invalid_token(): void
    {
        $this->get('/order/not-a-real-token')->assertNotFound();
        $this->get('/pay/not-a-real-token')->assertNotFound();
    }
}
