<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CreatePaymentOrderRequest;
use App\Models\ApiClient;
use App\Models\PaymentOrder;
use App\Services\Orders\OrderService;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\PaymentProviderManager;
use App\Services\SettingService;
use App\Services\Webhooks\PaymentWebhookService;
use App\Support\Money;
use App\Support\OrderTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        $orders = PaymentOrder::query()
            ->where('api_client_id', $client->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (PaymentOrder $order): array => $this->resource($order));

        return response()->json(['data' => $orders]);
    }

    public function store(
        CreatePaymentOrderRequest $request,
        OrderService $orders,
        SettingService $settings,
        PaymentProviderManager $providers,
    ): JsonResponse {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $currency = Currency::from((string) $request->validated('collection_currency'));

        try {
            $provider = $providers->forCollection($currency);
        } catch (\Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if ($client->isSandbox() && ! $provider->isSandbox()) {
            return response()->json(['message' => 'A sandbox API key cannot create orders on a live provider.'], 403);
        }

        if (! $client->isSandbox() && $provider->isSandbox()) {
            return response()->json(['message' => 'A live API key requires a live payment provider.'], 403);
        }

        try {
            $result = $orders->create([
                'collection_currency' => (string) $request->validated('collection_currency'),
                'settlement_currency' => (string) ($request->validated('settlement_currency') ?: 'NGN'),
                'amount' => $request->validated('amount'),
                'expiry_minutes' => (int) ($request->validated('expiry_minutes') ?: $settings->defaultExpiryMinutes()),
                'creator_name' => (string) $request->validated('creator_name'),
                'creator_email' => (string) $request->validated('creator_email'),
                'creator_phone' => $request->validated('creator_phone'),
                'customer_note' => $request->validated('customer_note'),
                'bank_code' => (string) $request->validated('bank_code'),
                'account_number' => (string) $request->validated('account_number'),
                'terms_accepted' => true,
                'api_client_id' => $client->id,
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => 'The payment order could not be created.',
                'errors' => $exception->errors(),
            ], 422);
        } catch (PaymentProviderException $exception) {
            return response()->json([
                'message' => 'The payment provider could not complete this request.',
                'error' => $exception->getMessage(),
            ], 502);
        }

        $order = $result->order->load(['beneficiary', 'virtualAccount']);

        return response()->json([
            'data' => $this->resource($order, $result->managementToken, $result->publicToken),
            'meta' => [
                'environment' => $client->environment,
                'provider' => $order->payment_provider,
                'sandbox' => $order->payment_provider === 'sandbox',
            ],
        ], 201);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        $order = $this->findOrder($request, $reference);

        return response()->json(['data' => $this->resource($order)]);
    }

    public function sandboxPay(Request $request, string $reference, PaymentWebhookService $webhooks): JsonResponse
    {
        abort_if(app()->environment('production'), 404);
        abort_unless((bool) config('nara.sandbox.enabled'), 404);

        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        if (! $client->isSandbox()) {
            return response()->json(['message' => 'Only sandbox API clients can simulate payments.'], 403);
        }

        $order = $this->findOrder($request, $reference);

        if ($order->payment_provider !== 'sandbox') {
            return response()->json(['message' => 'Only sandbox orders can be simulated.'], 422);
        }

        $validated = $request->validate([
            'amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
        ]);

        $amountMinor = ! blank($validated['amount'] ?? null)
            ? Money::fromDecimal((string) $validated['amount'], $order->collection_currency)->minor
            : (int) ($order->collection_amount_minor ?? 0);

        if ($amountMinor <= 0) {
            return response()->json(['message' => 'A positive sandbox amount is required for an open-amount order.'], 422);
        }

        if (! $order->isOpenAmount() && $amountMinor !== $order->collection_amount_minor) {
            return response()->json([
                'message' => 'The sandbox amount does not match the fixed order amount. Use the exact amount or create an open-amount order to test mismatches.',
            ], 422);
        }

        $event = $webhooks->ingestSandbox([
            'event_id' => 'sbx_'.bin2hex(random_bytes(8)),
            'type' => 'collection.successful',
            'order_reference' => $order->public_reference,
            'transaction_id' => 'sbxtxn_'.bin2hex(random_bytes(8)),
            'amount_minor' => $amountMinor,
            'currency' => $order->collection_currency->value,
            'provider_reference' => $order->provider_reference,
            'paid_at' => now()->toIso8601String(),
        ]);

        $order->refresh();

        return response()->json([
            'message' => 'Sandbox payment event accepted. Queue workers must process it.',
            'event_id' => $event->id,
            'queued' => true,
            'data' => $this->resource($order),
        ], 202);
    }

    private function findOrder(Request $request, string $reference): PaymentOrder
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        $order = PaymentOrder::query()
            ->where('api_client_id', $client->id)
            ->where('public_reference', $reference)
            ->first();

        if ($order === null) {
            throw new NotFoundHttpException('Payment order not found for this API client.');
        }

        $order->load(['beneficiary', 'virtualAccount', 'collections', 'settlement.payouts', 'conversions']);

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function resource(PaymentOrder $order, ?string $managementToken = null, ?string $publicToken = null): array
    {
        $tracking = OrderTracker::for($order);
        $account = $order->virtualAccount;

        return [
            'reference' => $order->public_reference,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'tracking' => [
                'state' => $tracking['state'],
                'headline' => $tracking['headline'],
                'message' => $tracking['message'],
                'steps' => $tracking['steps'],
            ],
            'collection_currency' => $order->collection_currency->value,
            'settlement_currency' => $order->settlement_currency->value,
            'is_open_amount' => $order->isOpenAmount(),
            'requested_amount' => $order->isOpenAmount() ? null : $order->collectionMoney()->toDecimal(),
            'collected_amount' => $order->paid_at ? $order->collectionMoney()->toDecimal() : null,
            'commission' => $order->commissionMoney()->toDecimal(),
            'payout_estimate' => $order->netSettlementMoney()?->toDecimal(),
            'exchange_rate' => $order->exchange_rate,
            'virtual_account' => $account ? [
                'bank_name' => $account->bank_name,
                'bank_code' => $account->bank_code,
                'account_number' => $account->accountNumber(),
                'account_name' => $account->account_name,
                'expires_at' => $account->expires_at?->toIso8601String(),
                'instructions' => $account->payment_instructions ?? [],
            ] : null,
            'beneficiary' => [
                'bank_name' => $order->beneficiary?->bank_name,
                'account_name' => $order->beneficiary?->account_name,
                'account_number_masked' => $order->beneficiary?->maskedAccountNumber(),
            ],
            'payment_url' => $publicToken
                ? route('pay.show', ['token' => $publicToken])
                : ($order->public_token_encrypted ? $order->payUrl() : null),
            'management_url' => $managementToken ? route('orders.show', ['token' => $managementToken]) : null,
            'expires_at' => $order->payment_expires_at->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'settled_at' => $order->settled_at?->toIso8601String(),
            'requires_review' => $order->requires_review,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
