<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProviderCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CreatePaymentOrderRequest;
use App\Models\ApiClient;
use App\Models\PaymentOrder;
use App\Models\Refund;
use App\Services\Admin\AdminAlertService;
use App\Services\Orders\OrderService;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Risk\FraudRiskService;
use App\Services\SettingService;
use App\Services\Webhooks\PaymentWebhookService;
use App\Support\Money;
use App\Support\OrderTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::in(array_column(OrderStatus::cases(), 'value'))],
            'reference' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = PaymentOrder::query()
            ->where('api_client_id', $client->id)
            ->with(['beneficiary', 'collections', 'settlement', 'settlementHolds', 'virtualAccount']);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['reference'])) {
            $query->where('public_reference', 'like', $filters['reference'].'%');
        }

        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        $paginator = $query->latest()->paginate((int) ($filters['per_page'] ?? 25));

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn (PaymentOrder $order): array => $this->resource($order))
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'has_more' => $paginator->hasMorePages(),
            ],
            'links' => [
                'next' => $paginator->nextPageUrl(),
                'previous' => $paginator->previousPageUrl(),
            ],
        ]);
    }

    public function store(
        CreatePaymentOrderRequest $request,
        OrderService $orders,
        SettingService $settings,
        PaymentProviderManager $providers,
        FraudRiskService $risk,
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

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));

        if ($idempotencyKey !== '' && preg_match('/^[A-Za-z0-9._:-]{1,100}$/', $idempotencyKey) !== 1) {
            return response()->json([
                'message' => 'Idempotency-Key must be 1-100 characters using letters, numbers, dot, underscore, colon or hyphen.',
            ], 422);
        }

        $validated = $request->validated();
        $requestHash = hash('sha256', json_encode($validated));
        $idempotencyId = null;

        if ($idempotencyKey !== '') {
            $now = now();

            $inserted = DB::table('api_idempotency_keys')->insertOrIgnore([
                'api_client_id' => $client->id,
                'key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $record = DB::table('api_idempotency_keys')
                ->where('api_client_id', $client->id)
                ->where('key', $idempotencyKey)
                ->first();

            if ($record === null) {
                return response()->json(['message' => 'Unable to reserve the idempotency key. Please retry.'], 500);
            }

            if ($inserted === 0) {
                if (! hash_equals((string) $record->request_hash, $requestHash)) {
                    return response()->json([
                        'message' => 'This Idempotency-Key was already used with a different request body.',
                    ], 409);
                }

                if ($record->response_encrypted !== null) {
                    $replay = json_decode(Crypt::decryptString((string) $record->response_encrypted), true) ?: [];

                    return response()->json($replay, (int) ($record->response_status ?: 200))
                        ->header('Idempotent-Replay', 'true');
                }

                return response()->json([
                    'message' => 'A request with this Idempotency-Key is already being processed. Retry shortly.',
                ], 409)->header('Retry-After', '2');
            }

            $idempotencyId = (int) $record->id;
        }

        try {
            $result = $orders->create([
                'collection_currency' => (string) $validated['collection_currency'],
                'settlement_currency' => (string) ($validated['settlement_currency'] ?? 'NGN'),
                'amount' => $validated['amount'] ?? null,
                'expiry_minutes' => (int) ($validated['expiry_minutes'] ?? $settings->defaultExpiryMinutes()),
                'creator_name' => (string) $validated['creator_name'],
                'creator_email' => (string) $validated['creator_email'],
                'creator_phone' => $validated['creator_phone'] ?? null,
                'customer_note' => $validated['customer_note'] ?? null,
                'bank_code' => (string) $validated['bank_code'],
                'account_number' => (string) $validated['account_number'],
                'terms_accepted' => true,
                'api_client_id' => $client->id,
            ]);
        } catch (ValidationException $exception) {
            $this->releaseIdempotencyKey($idempotencyId);

            return response()->json([
                'message' => 'The payment order could not be created.',
                'errors' => $exception->errors(),
            ], 422);
        } catch (PaymentProviderException $exception) {
            $this->releaseIdempotencyKey($idempotencyId);

            return response()->json([
                'message' => 'The payment provider could not complete this request.',
                'error' => $exception->getMessage(),
            ], 502);
        } catch (\Throwable $exception) {
            $this->releaseIdempotencyKey($idempotencyId);

            throw $exception;
        }

        $order = $result->order->load(['beneficiary', 'virtualAccount']);

        $body = [
            'data' => $this->resource($order, $result->managementToken, $result->publicToken),
            'meta' => [
                'environment' => $client->environment,
                'provider' => $order->payment_provider,
                'sandbox' => $order->payment_provider === 'sandbox',
            ],
        ];

        if ($idempotencyId !== null) {
            DB::table('api_idempotency_keys')->where('id', $idempotencyId)->update([
                'response_status' => 201,
                'response_encrypted' => Crypt::encryptString((string) json_encode($body)),
                'payment_order_id' => $order->id,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return response()->json($body, 201);
    }

    private function releaseIdempotencyKey(?int $id): void
    {
        if ($id !== null) {
            DB::table('api_idempotency_keys')->where('id', $id)->delete();
        }
    }

    public function refund(
        Request $request,
        string $reference,
        AdminAlertService $alerts,
        PaymentProviderManager $providers,
        FraudRiskService $risk,
    ): JsonResponse {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');
        $order = $this->findOrder($request, $reference);

        if ($order->paid_at === null || $order->collection_amount_minor === null) {
            return response()->json(['message' => 'A refund can only be requested after a confirmed collection.'], 422);
        }

        try {
            $provider = $providers->driver($order->payment_provider);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => 'The collection provider is unavailable for refunds.',
                'error' => $exception->getMessage(),
            ], 422);
        }

        if (! $provider->capabilities()->supports(ProviderCapability::Refund)) {
            return response()->json([
                'message' => 'The collection provider does not support refunds for this order.',
            ], 422);
        }

        $validated = $request->validate([
            'amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $amount = blank($validated['amount'] ?? null)
            ? $order->refundableMoney()
            : Money::fromDecimal((string) $validated['amount'], $order->collection_currency);

        $refundable = $order->refundableMoney();

        if ($amount->minor <= 0 || $amount->compareTo($refundable) > 0) {
            return response()->json(['message' => 'The refund amount must be greater than zero and no more than '.$refundable->format().' after retaining NARA commission.'], 422);
        }

        $requested = (int) $order->refunds()
            ->whereIn('status', ['requested', 'pending', 'completed', 'successful'])
            ->sum('amount_minor');

        if ($requested + $amount->minor > $refundable->minor) {
            return response()->json(['message' => 'The total requested refunds exceed the refundable amount after retaining NARA commission.'], 422);
        }

        $idempotency = trim((string) $request->header('Idempotency-Key', ''));

        if ($idempotency !== '' && preg_match('/^[A-Za-z0-9._:-]{1,100}$/', $idempotency) !== 1) {
            return response()->json(['message' => 'Idempotency-Key must be 1-100 safe characters.'], 422);
        }

        $key = 'api-refund:'.$client->id.':'.($idempotency !== '' ? $idempotency : (string) Str::ulid());

        $existing = Refund::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            return response()->json(['data' => $this->refundResource($existing)], 200);
        }

        $risk->assessRefund($order, $amount->minor);

        $refund = Refund::query()->create([
            'payment_order_id' => $order->id,
            'collection_id' => $order->collections()->latest('id')->value('id'),
            'provider' => $order->payment_provider,
            'amount_minor' => $amount->minor,
            'currency' => $amount->currency->value,
            'status' => 'requested',
            'idempotency_key' => $key,
            'reason' => $validated['reason'],
            'requested_by_user_id' => $client->user_id,
        ]);

        $alerts->send('Developer requested a refund', [
            'Order: '.$order->public_reference,
            'Amount: '.$amount->format(),
            'Reason: '.mb_substr($validated['reason'], 0, 300),
            'Developer API client: '.$client->name,
            'Open the order to process the refund.',
        ], ['super_admin', 'finance']);

        return response()->json(['data' => $this->refundResource($refund->refresh())], 202);
    }

    /**
     * @return array<string, mixed>
     */
    private function refundResource(Refund $refund): array
    {
        return [
            'id' => $refund->id,
            'status' => $refund->status,
            'amount' => Money::fromMinor($refund->amount_minor, $refund->currency)->toDecimal(),
            'currency' => $refund->currency->value,
            'provider_reference' => $refund->provider_reference,
            'reason' => $refund->reason,
            'created_at' => $refund->created_at?->toIso8601String(),
        ];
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

        $order->load(['beneficiary', 'virtualAccount', 'collections', 'settlement.payouts', 'settlementHolds', 'conversions']);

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
            'settlement_status' => $order->settlement?->status->value,
            'beneficiary_verification_status' => $order->beneficiary?->kyc_status,
            'verification_required' => $order->activeSettlementHold() !== null,
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
