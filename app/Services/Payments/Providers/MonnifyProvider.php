<?php

namespace App\Services\Payments\Providers;

use App\Enums\Currency;
use App\Enums\PayoutStatus;
use App\Enums\ProviderCapability;
use App\Models\VirtualAccount;
use App\Services\Payments\DTO\BankVerificationRequest;
use App\Services\Payments\DTO\BankVerificationResult;
use App\Services\Payments\DTO\CollectionLookupResult;
use App\Services\Payments\DTO\ConversionRequest;
use App\Services\Payments\DTO\ConversionResult;
use App\Services\Payments\DTO\PayoutRequest;
use App\Services\Payments\DTO\PayoutResult;
use App\Services\Payments\DTO\ProviderWebhookEvent;
use App\Services\Payments\DTO\QuoteRequest;
use App\Services\Payments\DTO\QuoteResult;
use App\Services\Payments\DTO\RefundRequest;
use App\Services\Payments\DTO\RefundResult;
use App\Services\Payments\DTO\VirtualAccountRequest;
use App\Services\Payments\DTO\VirtualAccountResult;
use App\Services\Payments\DTO\WebhookVerificationResult;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Monnify integration.
 *
 * Endpoints used are the documented Monnify v1/v2 API:
 *  - POST /api/v1/auth/login
 *  - POST /api/v1/bank-transfer/reserved-accounts
 *  - GET  /api/v1/disbursements/account/validate
 *  - GET  /api/v2/bank-transfer/reserved-accounts/transactions
 *  - POST /api/v2/disbursements/single
 *  - GET  /api/v2/disbursements/single/summary
 */
final class MonnifyProvider extends AbstractProvider
{
    public function createVirtualAccount(VirtualAccountRequest $request): VirtualAccountResult
    {
        if (! $this->capabilities()->supports(ProviderCapability::NgnVirtualAccount) || $request->currency !== Currency::NGN) {
            $this->unsupported(ProviderCapability::NgnVirtualAccount);
        }

        $this->requireConfig('api_key', 'secret_key', 'contract_code');

        $response = $this->authenticatedPost('/api/v1/bank-transfer/reserved-accounts', [
            'accountReference' => $request->orderReference,
            'accountName' => mb_substr($request->customerName, 0, 100),
            'currencyCode' => $request->currency->value,
            'contractCode' => $this->config['contract_code'],
            'customerEmail' => $request->customerEmail ?: 'payer@'.$this->brandDomain(),
            'customerName' => mb_substr($request->customerName, 0, 100),
            'reservedAccountType' => 'INVOICE',
        ]);

        $body = $response['responseBody'] ?? $response;
        $accounts = $body['accounts'] ?? [];

        if (! is_array($accounts) || $accounts === []) {
            throw new PaymentProviderException('Monnify did not return a reserved account.', ['provider' => $this->slug()]);
        }

        $account = $accounts[0];

        return new VirtualAccountResult(
            accountNumber: (string) ($account['accountNumber'] ?? ''),
            accountName: (string) ($account['accountName'] ?? $body['accountName'] ?? $request->customerName),
            bankName: (string) ($account['bankName'] ?? 'Monnify partner bank'),
            bankCode: isset($account['bankCode']) ? (string) $account['bankCode'] : null,
            providerReference: (string) ($body['accountReference'] ?? $request->orderReference),
            expiresAt: $request->expiresAt,
            instructions: [
                $request->expectedAmount !== null ? 'Transfer the exact amount to the reserved account shown.' : 'Transfer any amount to the reserved account. Monnify does not enforce the amount at account level.',
                'Monnify account numbers do not enforce a time expiry. NARA closes the order at the displayed time and reconciles any late transfer.',
            ],
            raw: $response,
        );
    }

    public function verifyBankAccount(BankVerificationRequest $request): BankVerificationResult
    {
        if (! $this->capabilities()->supports(ProviderCapability::BankVerification)) {
            $this->unsupported(ProviderCapability::BankVerification);
        }

        $this->requireConfig('api_key', 'secret_key');

        $response = $this->authenticatedGet('/api/v1/disbursements/account/validate', [
            'accountNumber' => $request->accountNumber,
            'bankCode' => $request->bankCode,
        ]);

        $body = $response['responseBody'] ?? [];
        $accountName = $body['accountName'] ?? null;

        if (! is_string($accountName) || $accountName === '') {
            return new BankVerificationResult(false, null, null, 'The bank did not return an account name.', $response);
        }

        return new BankVerificationResult(true, $accountName, null, null, $response);
    }

    public function expireVirtualAccount(VirtualAccount $account): bool
    {
        $this->unsupported(ProviderCapability::ExpireVirtualAccount);
    }

    public function lookupCollection(string $reference): CollectionLookupResult
    {
        $this->requireConfig('api_key', 'secret_key');

        $response = $this->authenticatedGet('/api/v2/bank-transfer/reserved-accounts/transactions', [
            'accountReference' => $reference,
            'page' => 0,
            'size' => 10,
        ]);

        $body = $response['responseBody'] ?? [];
        $items = is_array($body) && isset($body['content']) && is_array($body['content'])
            ? $body['content']
            : (is_array($body) ? $body : []);

        $successful = collect($items)->first(function ($item): bool {
            return is_array($item) && strtoupper((string) ($item['paymentStatus'] ?? '')) === 'PAID';
        });

        if (! is_array($successful)) {
            return new CollectionLookupResult(
                CollectionLookupResult::STATUS_PENDING,
                'NGN',
                0,
                null,
                $reference,
                null,
                'No successful Monnify transaction found for this account reference.',
                $response,
            );
        }

        $amount = Money::fromDecimal((string) ($successful['amountPaid'] ?? '0'), Currency::NGN);

        return new CollectionLookupResult(
            CollectionLookupResult::STATUS_SUCCESSFUL,
            'NGN',
            $amount->minor,
            isset($successful['transactionReference']) ? (string) $successful['transactionReference'] : null,
            $reference,
            isset($successful['paidOn']) ? (string) $successful['paidOn'] : null,
            null,
            $response,
        );
    }

    public function initiatePayout(PayoutRequest $request): PayoutResult
    {
        if (! $this->capabilities()->supports(ProviderCapability::Payout)) {
            $this->unsupported(ProviderCapability::Payout);
        }

        $this->requireConfig('api_key', 'secret_key', 'source_account_number');

        $response = $this->authenticatedPost('/api/v2/disbursements/single', [
            'amount' => (float) $request->amount->toDecimal(),
            'reference' => $request->reference,
            'narration' => mb_substr($request->narration, 0, 100),
            'destinationBankCode' => $request->bankCode,
            'destinationAccountNumber' => $request->accountNumber,
            'destinationAccountName' => $request->accountName,
            'currency' => $request->currency->value,
            'sourceAccountNumber' => $this->config['source_account_number'],
        ]);

        $body = $response['responseBody'] ?? [];
        $status = $this->mapPayoutStatus((string) ($body['status'] ?? 'PENDING'));

        if ($status === PayoutStatus::Failed) {
            throw new PaymentProviderException('Monnify rejected the payout: '.($body['statusDescription'] ?? 'unknown error'), $response);
        }

        return new PayoutResult(
            status: $status,
            providerReference: (string) ($body['reference'] ?? $request->reference),
            amount: $request->amount,
            message: isset($body['statusDescription']) ? (string) $body['statusDescription'] : null,
            raw: $response,
        );
    }

    public function lookupPayout(string $reference): PayoutResult
    {
        $this->requireConfig('api_key', 'secret_key');

        $response = $this->authenticatedGet('/api/v2/disbursements/single/summary', ['reference' => $reference]);
        $body = $response['responseBody'] ?? [];
        $status = $this->mapPayoutStatus((string) ($body['status'] ?? 'PENDING'));
        $currency = Currency::tryFrom((string) ($body['currency'] ?? 'NGN')) ?? Currency::NGN;
        $amount = Money::fromDecimal((string) ($body['amount'] ?? '0'), $currency);

        return new PayoutResult(
            status: $status,
            providerReference: (string) ($body['reference'] ?? $reference),
            amount: $amount,
            message: isset($body['statusDescription']) ? (string) $body['statusDescription'] : null,
            raw: $response,
        );
    }

    public function getQuote(QuoteRequest $request): QuoteResult
    {
        $this->unsupported(ProviderCapability::Conversion);
    }

    public function executeConversion(ConversionRequest $request): ConversionResult
    {
        $this->unsupported(ProviderCapability::Conversion);
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $this->unsupported(ProviderCapability::Refund);
    }

    public function verifyWebhook(Request $request): WebhookVerificationResult
    {
        $raw = $request->getContent();
        $secret = (string) ($this->config['webhook_secret'] ?? $this->config['secret_key'] ?? '');
        $signature = (string) $request->header('monnify-signature', '');
        $valid = $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha512', $raw, $secret), $signature);
        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];
        $eventType = isset($payload['eventType']) ? (string) $payload['eventType'] : null;
        $eventData = is_array($payload['eventData'] ?? null) ? $payload['eventData'] : [];
        $key = (string) ($eventData['transactionReference'] ?? $eventData['reference'] ?? hash('sha256', $raw));

        return new WebhookVerificationResult(
            valid: $valid,
            provider: $this->slug(),
            idempotencyKey: $this->slug().':'.$key,
            payload: $payload,
            headers: $this->headers($request),
            eventId: $key,
            eventType: $eventType,
            message: $valid ? null : 'Invalid Monnify webhook signature.',
        );
    }

    public function parseWebhook(array $payload): ProviderWebhookEvent
    {
        $eventType = (string) ($payload['eventType'] ?? '');
        $data = is_array($payload['eventData'] ?? null) ? $payload['eventData'] : [];
        $product = is_array($data['product'] ?? null) ? $data['product'] : [];
        $reference = (string) ($product['reference'] ?? $data['accountReference'] ?? $data['paymentReference'] ?? '');
        $currency = Currency::tryFrom((string) ($data['currency'] ?? 'NGN')) ?? Currency::NGN;
        $amount = isset($data['amountPaid'])
            ? Money::fromDecimal((string) $data['amountPaid'], $currency)->minor
            : (isset($data['amount']) ? Money::fromDecimal((string) $data['amount'], $currency)->minor : null);

        $type = match ($eventType) {
            'SUCCESSFUL_TRANSACTION' => ProviderWebhookEvent::COLLECTION_SUCCESSFUL,
            'REJECTED_PAYMENT', 'FAILED_TRANSACTION' => ProviderWebhookEvent::COLLECTION_FAILED,
            'SUCCESSFUL_DISBURSEMENT' => ProviderWebhookEvent::PAYOUT_SUCCESSFUL,
            'FAILED_DISBURSEMENT' => ProviderWebhookEvent::PAYOUT_FAILED,
            'REVERSED_DISBURSEMENT' => ProviderWebhookEvent::PAYOUT_REVERSED,
            'SUCCESSFUL_REFUND' => ProviderWebhookEvent::REFUND_SUCCESSFUL,
            'FAILED_REFUND' => ProviderWebhookEvent::REFUND_FAILED,
            default => ProviderWebhookEvent::UNKNOWN,
        };

        return new ProviderWebhookEvent(
            type: $type,
            orderReference: $reference,
            providerTransactionId: isset($data['transactionReference']) ? (string) $data['transactionReference'] : null,
            amountMinor: $amount,
            currency: $currency,
            providerReference: isset($data['reference']) ? (string) $data['reference'] : null,
            paidAt: isset($data['paidOn']) ? (string) $data['paidOn'] : null,
            reason: isset($data['statusDescription']) ? (string) $data['statusDescription'] : null,
            raw: $payload,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function authHeaders(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function authenticatedPost(string $path, array $data): array
    {
        return $this->sendAuthenticated('post', $path, $data);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function authenticatedGet(string $path, array $query = []): array
    {
        return $this->sendAuthenticated('get', $path, $query);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sendAuthenticated(string $method, string $path, array $data): array
    {
        $response = Http::baseUrl($this->baseUrl())
            ->withToken($this->accessToken())
            ->acceptJson()
            ->connectTimeout((int) config('payments.http.connect_timeout', 10))
            ->timeout((int) config('payments.http.timeout', 20))
            ->{$method}($path, $data);

        if ($response->status() === 401) {
            Cache::forget($this->tokenCacheKey());
            $response = Http::baseUrl($this->baseUrl())
                ->withToken($this->accessToken())
                ->acceptJson()
                ->timeout((int) config('payments.http.timeout', 20))
                ->{$method}($path, $data);
        }

        if ($response->failed()) {
            throw new PaymentProviderException(
                'Monnify request failed: '.($response->json('responseMessage') ?? 'HTTP '.$response->status()),
                ['status' => $response->status()],
                $response->status(),
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new PaymentProviderException('Monnify returned a non-JSON response.');
        }

        return $json;
    }

    private function accessToken(): string
    {
        $this->requireConfig('api_key', 'secret_key');

        return Cache::remember($this->tokenCacheKey(), now()->addMinutes(50), function (): string {
            $response = Http::baseUrl($this->baseUrl())
                ->withBasicAuth((string) $this->config['api_key'], (string) $this->config['secret_key'])
                ->acceptJson()
                ->timeout((int) config('payments.http.timeout', 20))
                ->post('/api/v1/auth/login');

            if ($response->failed()) {
                throw new PaymentProviderException('Monnify authentication failed.', ['status' => $response->status()], $response->status());
            }

            $token = $response->json('responseBody.accessToken');

            if (! is_string($token) || $token === '') {
                throw new PaymentProviderException('Monnify authentication response did not include an access token.');
            }

            $expiresIn = (int) ($response->json('responseBody.expiresIn') ?? 3600);

            if ($expiresIn < 3660) {
                Cache::put($this->tokenCacheKey(), $token, Carbon::now()->addSeconds(max(60, $expiresIn - 60)));
            }

            return $token;
        });
    }

    private function tokenCacheKey(): string
    {
        return 'nara.monnify.token.'.substr(hash('sha256', (string) ($this->config['api_key'] ?? '')), 0, 16);
    }

    private function mapPayoutStatus(string $status): PayoutStatus
    {
        return match (strtoupper($status)) {
            'SUCCESS', 'SUCCESSFUL', 'COMPLETED', 'PAID' => PayoutStatus::Successful,
            'FAILED', 'REJECTED' => PayoutStatus::Failed,
            'REVERSED' => PayoutStatus::Reversed,
            'PENDING', 'AWAITING_OTP' => PayoutStatus::Processing,
            'IN_PROGRESS', 'PROCESSING' => PayoutStatus::Processing,
            default => PayoutStatus::Unknown,
        };
    }

    private function brandDomain(): string
    {
        return (string) config('nara.brand.domain', 'getnara.com');
    }

    /**
     * @return array<string, string>
     */
    private function headers(Request $request): array
    {
        return collect($request->headers->all())
            ->map(fn (array $values): string => (string) ($values[0] ?? ''))
            ->only(['monnify-signature', 'content-type', 'user-agent'])
            ->all();
    }
}
