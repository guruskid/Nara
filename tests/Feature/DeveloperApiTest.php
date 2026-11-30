<?php

namespace Tests\Feature;

use App\Models\PaymentOrder;
use App\Services\Api\ApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeveloperApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_api_requires_a_valid_key(): void
    {
        $this->getJson('/api/v1/currencies')->assertUnauthorized();
        $this->withHeader('X-API-Key', 'wrong')->getJson('/api/v1/currencies')->assertUnauthorized();
    }

    public function test_api_creates_an_open_amount_order(): void
    {
        $issued = app(ApiKeyService::class)->issue('Test integration', 'sandbox', 120);

        $response = $this->withHeader('X-API-Key', $issued['key'])->postJson('/api/v1/payment-orders', [
            'collection_currency' => 'GHS',
            'creator_name' => 'API Tester',
            'creator_email' => 'api@example.com',
            'bank_code' => '058',
            'account_number' => '2222333344',
            'terms_accepted' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.collection_currency', 'GHS')
            ->assertJsonPath('data.is_open_amount', true)
            ->assertJsonPath('data.settlement_currency', 'NGN')
            ->assertJsonStructure([
                'data' => [
                    'reference', 'status', 'tracking', 'virtual_account' => ['bank_name', 'account_number'],
                    'payment_url', 'management_url',
                ],
            ]);

        $reference = $response->json('data.reference');
        $order = PaymentOrder::query()->where('public_reference', $reference)->firstOrFail();

        $this->assertSame($issued['client']->id, $order->api_client_id);
        $this->assertNull($order->collection_amount_minor);
    }

    public function test_api_rejects_disposable_email_addresses(): void
    {
        $issued = app(ApiKeyService::class)->issue('Disposable email test', 'sandbox');

        $this->withHeader('X-API-Key', $issued['key'])->postJson('/api/v1/payment-orders', [
            'collection_currency' => 'NGN',
            'amount' => '1000',
            'creator_name' => 'Temporary API User',
            'creator_email' => 'temp@mailinator.com',
            'bank_code' => '058',
            'account_number' => '8888999900',
            'terms_accepted' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('creator_email');

        $this->assertSame(0, PaymentOrder::query()->count());
    }

    public function test_api_signing_can_be_required_for_a_client(): void
    {
        $issued = app(ApiKeyService::class)->issue('Signing integration', 'sandbox');
        $secret = 'test-signing-secret';
        $issued['client']->update([
            'signing_secret_encrypted' => $secret,
            'require_request_signing' => true,
        ]);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/currencies')
            ->assertUnauthorized();

        $timestamp = (string) time();
        $nonce = 'nonce-'.bin2hex(random_bytes(8));
        $signature = hash_hmac('sha256', implode("\n", [$timestamp, $nonce, 'GET', '/api/v1/currencies', '']), $secret);

        $this->withHeaders([
            'X-API-Key' => $issued['key'],
            'X-NARA-Timestamp' => $timestamp,
            'X-NARA-Nonce' => $nonce,
            'X-NARA-Signature' => $signature,
            'Accept' => 'application/json',
        ])->get('/api/v1/currencies')->assertOk();

        $this->withHeaders([
            'X-API-Key' => $issued['key'],
            'X-NARA-Timestamp' => $timestamp,
            'X-NARA-Nonce' => $nonce,
            'X-NARA-Signature' => $signature,
            'Accept' => 'application/json',
        ])->get('/api/v1/currencies')->assertUnauthorized();
    }

    public function test_api_order_access_is_scoped_to_the_client(): void
    {
        $first = app(ApiKeyService::class)->issue('First', 'sandbox');
        $second = app(ApiKeyService::class)->issue('Second', 'sandbox');

        $created = $this->withHeader('X-API-Key', $first['key'])->postJson('/api/v1/payment-orders', [
            'collection_currency' => 'NGN',
            'amount' => '1000',
            'creator_name' => 'API Tester',
            'creator_email' => 'api@example.com',
            'bank_code' => '058',
            'account_number' => '3333444455',
            'terms_accepted' => true,
        ])->json('data.reference');

        $this->withHeader('X-API-Key', $first['key'])
            ->getJson('/api/v1/payment-orders/'.$created)
            ->assertOk();

        $this->withHeader('X-API-Key', $second['key'])
            ->getJson('/api/v1/payment-orders/'.$created)
            ->assertNotFound();
    }

    public function test_sandbox_api_can_simulate_payment_and_tracking_updates(): void
    {
        $issued = app(ApiKeyService::class)->issue('Sandbox integration', 'sandbox');

        $reference = $this->withHeader('X-API-Key', $issued['key'])->postJson('/api/v1/payment-orders', [
            'collection_currency' => 'NGN',
            'amount' => '5000',
            'creator_name' => 'Sandbox API',
            'creator_email' => 'sandbox@example.com',
            'bank_code' => '058',
            'account_number' => '4444555566',
            'terms_accepted' => true,
        ])->json('data.reference');

        $this->withHeader('X-API-Key', $issued['key'])
            ->postJson('/api/v1/sandbox/payment-orders/'.$reference.'/pay')
            ->assertStatus(202)
            ->assertJsonPath('queued', true);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/payment-orders/'.$reference)
            ->assertOk()
            ->assertJsonPath('data.status', 'settled')
            ->assertJsonPath('data.tracking.state', 'settled');
    }

    public function test_api_responses_include_rate_limit_headers(): void
    {
        $issued = app(ApiKeyService::class)->issue('Header client', 'sandbox', 120);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/currencies')
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '120')
            ->assertHeader('X-RateLimit-Remaining', '119');
    }

    public function test_api_lists_supported_currencies_and_banks(): void
    {
        $issued = app(ApiKeyService::class)->issue('Meta integration', 'sandbox');

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/currencies')
            ->assertOk()
            ->assertJsonFragment(['code' => 'GHS'])
            ->assertJsonFragment(['code' => 'NGN']);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/banks')
            ->assertOk()
            ->assertJsonFragment(['code' => '058']);
    }
}
