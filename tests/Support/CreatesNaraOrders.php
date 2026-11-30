<?php

namespace Tests\Support;

use App\Enums\Currency;
use App\Models\PaymentOrder;
use App\Services\Orders\OrderService;
use App\Support\OrderCreationResult;
use App\Support\SecureToken;
use Illuminate\Testing\TestResponse;

trait CreatesNaraOrders
{
    protected function createNaraOrder(
        Currency $currency = Currency::NGN,
        ?string $amount = '100000',
        int $expiryMinutes = 60,
        string $accountNumber = '0123456789',
        string $email = 'creator@example.com',
        string $phone = '+2348012345678',
    ): OrderCreationResult {
        return app(OrderService::class)->create([
            'collection_currency' => $currency->value,
            'settlement_currency' => Currency::NGN->value,
            'amount' => $amount,
            'expiry_minutes' => $expiryMinutes,
            'creator_name' => 'Test Creator',
            'creator_email' => $email,
            'creator_phone' => $phone,
            'customer_note' => 'Test order',
            'bank_code' => '058',
            'bank_name' => 'Guaranty Trust Bank',
            'account_number' => $accountNumber,
            'terms_accepted' => true,
        ]);
    }

    /**
     * Advance an order through the legal lifecycle into a settled state.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function markOrderSettled(PaymentOrder $order, array $attributes = []): PaymentOrder
    {
        $order->forceFill(array_merge(['status' => 'paid', 'paid_at' => now()], $attributes))->save();
        $order->forceFill(['status' => 'processing'])->save();
        $order->forceFill(['status' => 'settled', 'settled_at' => now()])->save();

        return $order->refresh();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function sendSandboxCollectionWebhook(array $overrides = [], ?string $signature = null): TestResponse
    {
        $payload = array_merge([
            'event_id' => 'evt_'.SecureToken::generate(12),
            'type' => 'collection.successful',
            'order_reference' => 'NARA-TEST',
            'transaction_id' => 'txn_'.SecureToken::generate(12),
            'amount_minor' => 10_000_000,
            'currency' => 'NGN',
            'paid_at' => now()->toIso8601String(),
        ], $overrides);

        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature ??= hash_hmac('sha256', $raw, (string) config('payments.providers.sandbox.webhook_secret'));

        return $this->call(
            'POST',
            '/webhooks/sandbox',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_NARA_SANDBOX_SIGNATURE' => $signature,
            ],
            $raw,
        );
    }
}
