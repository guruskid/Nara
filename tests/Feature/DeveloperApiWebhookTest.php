<?php

namespace Tests\Feature;

use App\Models\ApiWebhookDelivery;
use App\Models\ApiWebhookEndpoint;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\Api\ApiKeyService;
use App\Services\Api\ApiWebhookService;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeveloperApiWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_order_creation_is_idempotent_with_a_key(): void
    {
        $issued = app(ApiKeyService::class)->issue('Idempotent client', 'sandbox');
        $payload = [
            'collection_currency' => 'NGN',
            'amount' => '2500',
            'creator_name' => 'Idempotent Tester',
            'creator_email' => 'idempotent@example.com',
            'bank_code' => '058',
            'account_number' => '5555666677',
            'terms_accepted' => true,
        ];

        $first = $this->withHeaders([
            'X-API-Key' => $issued['key'],
            'Idempotency-Key' => 'order-create-001',
        ])->postJson('/api/v1/payment-orders', $payload);

        $second = $this->withHeaders([
            'X-API-Key' => $issued['key'],
            'Idempotency-Key' => 'order-create-001',
        ])->postJson('/api/v1/payment-orders', $payload);

        $first->assertCreated();
        $second->assertStatus(201)->assertHeader('Idempotent-Replay', 'true');

        $this->assertSame($first->json('data.reference'), $second->json('data.reference'));
        $this->assertSame(1, PaymentOrder::query()->count());
    }

    public function test_idempotency_key_reuse_with_a_different_body_is_rejected(): void
    {
        $issued = app(ApiKeyService::class)->issue('Idempotent client', 'sandbox');
        $payload = [
            'collection_currency' => 'NGN',
            'amount' => '2500',
            'creator_name' => 'First Name',
            'creator_email' => 'idempotent@example.com',
            'bank_code' => '058',
            'account_number' => '5555666677',
            'terms_accepted' => true,
        ];

        $this->withHeaders(['X-API-Key' => $issued['key'], 'Idempotency-Key' => 'order-create-002'])
            ->postJson('/api/v1/payment-orders', $payload)
            ->assertCreated();

        $this->withHeaders(['X-API-Key' => $issued['key'], 'Idempotency-Key' => 'order-create-002'])
            ->postJson('/api/v1/payment-orders', array_merge($payload, ['creator_name' => 'Second Name']))
            ->assertStatus(409);
    }

    public function test_api_orders_are_paginated_and_filterable(): void
    {
        $issued = app(ApiKeyService::class)->issue('Paged client', 'sandbox');

        foreach ([1, 2, 3] as $index) {
            $this->withHeader('X-API-Key', $issued['key'])->postJson('/api/v1/payment-orders', [
                'collection_currency' => 'NGN',
                'amount' => (string) (1000 + $index),
                'creator_name' => 'Paged '.$index,
                'creator_email' => 'paged'.$index.'@example.com',
                'bank_code' => '058',
                'account_number' => '600000000'.$index,
                'terms_accepted' => true,
            ])->assertCreated();
        }

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/payment-orders?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.has_more', true);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/payment-orders?status=expired')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_webhook_delivery_is_signed_and_recorded(): void
    {
        Http::fake([
            'https://hooks.example.com/*' => Http::response('ok', 200),
        ]);

        $issued = app(ApiKeyService::class)->issue('Webhook client', 'sandbox');
        $endpoint = ApiWebhookEndpoint::query()->create([
            'api_client_id' => $issued['client']->id,
            'url' => 'https://hooks.example.com/nara',
            'description' => 'Test endpoint',
            'secret_encrypted' => 'test-secret',
            'events' => ['order.paid'],
            'active' => true,
        ]);

        $order = app(OrderService::class)->create([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '1000',
            'expiry_minutes' => 60,
            'creator_name' => 'Webhook Creator',
            'creator_email' => 'webhook@example.com',
            'bank_code' => '058',
            'account_number' => '7000000001',
            'terms_accepted' => true,
            'api_client_id' => $issued['client']->id,
        ])->order;

        $queued = app(ApiWebhookService::class)->dispatchForOrder($order, 'order.paid');

        $this->assertSame(1, $queued);

        $delivery = ApiWebhookDelivery::query()->firstOrFail();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame($endpoint->id, $delivery->api_webhook_endpoint_id);
        $this->assertSame(1, $delivery->attempts);

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://hooks.example.com/nara'
                && str_starts_with((string) $request->header('X-NARA-Signature')[0], 'sha256=')
                && $request->header('X-NARA-Event')[0] === 'order.paid';
        });
    }

    public function test_developer_can_manage_webhook_endpoints_from_the_portal(): void
    {
        $user = User::factory()->create();
        $user->refresh();
        $issued = app(ApiKeyService::class)->issue('Portal client', 'sandbox', userId: $user->id);

        $this->actingAs($user)
            ->get(route('developer.webhooks.index'))
            ->assertOk()
            ->assertSee('Add an endpoint');

        $this->actingAs($user)
            ->post(route('developer.webhooks.store'), [
                'api_client_id' => $issued['client']->id,
                'url' => 'https://hooks.example.com/nara',
                'description' => 'Portal endpoint',
                'events' => ['order.paid', 'order.settled'],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('api_webhook_endpoints', [
            'api_client_id' => $issued['client']->id,
            'url' => 'https://hooks.example.com/nara',
        ]);
    }

    public function test_endpoints_only_receive_subscribed_events(): void
    {
        $issued = app(ApiKeyService::class)->issue('Filtered client', 'sandbox');
        ApiWebhookEndpoint::query()->create([
            'api_client_id' => $issued['client']->id,
            'url' => 'https://hooks.example.com/nara',
            'secret_encrypted' => 'test-secret',
            'events' => ['order.settled'],
            'active' => true,
        ]);

        $order = app(OrderService::class)->create([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '1000',
            'expiry_minutes' => 60,
            'creator_name' => 'Filtered Creator',
            'creator_email' => 'filtered@example.com',
            'bank_code' => '058',
            'account_number' => '7000000002',
            'terms_accepted' => true,
            'api_client_id' => $issued['client']->id,
        ])->order;

        $queued = app(ApiWebhookService::class)->dispatchForOrder($order, 'order.paid');

        $this->assertSame(0, $queued);
        $this->assertSame(0, ApiWebhookDelivery::query()->count());
    }
}
