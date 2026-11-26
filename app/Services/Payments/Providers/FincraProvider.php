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

/**
 * Fincra integration for NGN bank resolution, payouts and executable FX quotes.
 *
 * Documented endpoints:
 *  - GET  /resolve
 *  - POST /disbursements/payouts
 *  - GET  /core/transactions/disbursements/by-customer-reference
 *  - POST /quotes/generate
 *  - POST /conversions/initiate
 *
 * Fincra virtual accounts are merchant/sub-account onboarding products and are
 * not used here as per-order temporary collection accounts. USD collection is
 * therefore reported as unsupported unless a separately approved programme is
 * configured. This adapter never fabricates a USD account number.
 */
final class FincraProvider extends AbstractProvider
{
    public function createVirtualAccount(VirtualAccountRequest $request): VirtualAccountResult
    {
        $this->unsupported(
            $request->currency === Currency::USD
                ? ProviderCapability::UsdVirtualAccount
                : ProviderCapability::NgnVirtualAccount
        );
    }

    public function verifyBankAccount(BankVerificationRequest $request): BankVerificationResult
    {
        $this->requireConfig('api_key');

        $response = $this->get('/resolve', [
            'accountNumber' => $request->accountNumber,
            'bankCode' => $request->bankCode,
        ]);

        $data = $this->unwrap($response);
        $name = $data['accountName'] ?? $data['account_name'] ?? null;

        if (! is_string($name) || $name === '') {
            return new BankVerificationResult(false, null, null, 'Fincra could not resolve this account.', $response);
        }

        return new BankVerificationResult(true, $name, null, null, $response);
    }

    public function expireVirtualAccount(VirtualAccount $account): bool
    {
        $this->unsupported(ProviderCapability::ExpireVirtualAccount);
    }

    public function lookupCollection(string $reference): CollectionLookupResult
    {
        throw new PaymentProviderException(
            'Fincra is not configured as a collection provider. Use the provider that issued the virtual account.',
            ['provider' => $this->slug()],
        );
    }

    public function initiatePayout(PayoutRequest $request): PayoutResult
    {
        $this->requireConfig('api_key', 'business_id');

        [$firstName, $lastName] = $this->splitName($request->accountName);

        $payload = [
            'sourceCurrency' => $request->currency->value,
            'destinationCurrency' => $request->currency->value,
            'amount' => (float) $request->amount->toDecimal(),
            'business' => $this->config['business_id'],
            'description' => mb_substr($request->narration, 0, 100),
            'customerReference' => $request->reference,
            'paymentDestination' => (string) ($this->config['payout_payment_destination'] ?? 'bank_account'),
            'beneficiary' => [
                'firstName' => $firstName,
                'lastName' => $lastName,
                'accountNumber' => $request->accountNumber,
                'accountHolderName' => $request->accountName,
                'bankCode' => $request->bankCode,
                'type' => 'individual',
                'country' => $request->country,
            ],
        ];

        if ($request->currency !== Currency::NGN) {
            $this->unsupported(ProviderCapability::Payout);
        }

        $response = $this->post('/disbursements/payouts', $payload);
        $data = $this->unwrap($response);
        $status = $this->mapStatus((string) ($data['status'] ?? 'processing'));

        if ($status === PayoutStatus::Failed) {
            throw new PaymentProviderException('Fincra rejected the payout: '.($data['message'] ?? 'unknown error'), $response);
        }

        return new PayoutResult(
            status: $status,
            providerReference: (string) ($data['reference'] ?? $data['customerReference'] ?? $request->reference),
            amount: $request->amount,
            message: isset($data['message']) ? (string) $data['message'] : null,
            raw: $response,
        );
    }

    public function lookupPayout(string $reference): PayoutResult
    {
        $this->requireConfig('api_key', 'business_id');

        $response = $this->get('/core/transactions/disbursements/by-customer-reference', [
            'business' => $this->config['business_id'],
            'customerReference' => $reference,
        ]);
        $data = $this->unwrap($response);
        $status = $this->mapStatus((string) ($data['status'] ?? 'unknown'));
        $currency = Currency::tryFrom((string) ($data['currency'] ?? $data['sourceCurrency'] ?? 'NGN')) ?? Currency::NGN;
        $amount = isset($data['amount'])
            ? Money::fromDecimal((string) $data['amount'], $currency)
            : Money::zero($currency);

        return new PayoutResult(
            status: $status,
            providerReference: (string) ($data['reference'] ?? $reference),
            amount: $amount,
            message: isset($data['message']) ? (string) $data['message'] : null,
            raw: $response,
        );
    }

    public function getQuote(QuoteRequest $request): QuoteResult
    {
        $this->requireConfig('api_key', 'business_id');

        $response = $this->post('/quotes/generate', [
            'sourceCurrency' => $request->sourceCurrency->value,
            'destinationCurrency' => $request->destinationCurrency->value,
            'amount' => (float) $request->amount->toDecimal(),
            'action' => $request->action,
            'transactionType' => $request->transactionType,
            'business' => $this->config['business_id'],
            'feeBearer' => 'business',
            'paymentDestination' => $request->paymentDestination,
            'paymentMethod' => $request->paymentMethod,
            'destinationCountry' => 'NG',
        ]);

        $data = $this->unwrap($response);
        $rate = $this->findRate($data);
        $destinationMinor = isset($data['destinationAmount'])
            ? Money::fromDecimal((string) $data['destinationAmount'], $request->destinationCurrency)->minor
            : $request->amount->convert($rate, $request->destinationCurrency)->minor;

        $destination = Money::fromMinor($destinationMinor, $request->destinationCurrency);
        $feeMinor = isset($data['fee']) ? Money::fromDecimal((string) $data['fee'], $request->destinationCurrency)->minor : 0;
        $reference = (string) ($data['reference'] ?? $data['quoteReference'] ?? $data['id'] ?? '');
        $expiresAt = isset($data['expiresAt']) ? Carbon::parse((string) $data['expiresAt']) : null;

        if ($reference === '') {
            throw new PaymentProviderException('Fincra returned a quote without a reference. The quote cannot be executed.', $response);
        }

        return new QuoteResult(
            rate: $rate,
            destinationAmount: $destination,
            fee: Money::fromMinor($feeMinor, $request->destinationCurrency),
            providerReference: $reference,
            expiresAt: $expiresAt,
            raw: $response,
        );
    }

    public function executeConversion(ConversionRequest $request): ConversionResult
    {
        $this->requireConfig('api_key', 'business_id');

        $response = $this->post('/conversions/initiate', [
            'business' => $this->config['business_id'],
            'quoteReference' => $request->quoteReference,
        ]);

        $data = $this->unwrap($response);
        $reference = (string) ($data['reference'] ?? $data['conversionReference'] ?? $data['id'] ?? $request->quoteReference);
        $rate = $this->findRate($data);
        $destinationMinor = isset($data['destinationAmount'])
            ? Money::fromDecimal((string) $data['destinationAmount'], $request->destinationCurrency)->minor
            : $request->amount->convert($rate, $request->destinationCurrency)->minor;

        return new ConversionResult(
            status: strtolower((string) ($data['status'] ?? 'pending')),
            providerReference: $reference,
            sourceAmount: $request->amount,
            destinationAmount: Money::fromMinor($destinationMinor, $request->destinationCurrency),
            executedRate: $rate,
            fee: Money::zero($request->destinationCurrency),
            raw: $response,
            message: isset($data['message']) ? (string) $data['message'] : null,
        );
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $this->unsupported(ProviderCapability::Refund);
    }

    public function verifyWebhook(Request $request): WebhookVerificationResult
    {
        $raw = $request->getContent();
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        $signature = (string) $request->header('x-fincra-signature', '');
        $valid = $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha512', $raw, $secret), $signature);
        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $key = (string) ($payload['eventId'] ?? $data['reference'] ?? $data['id'] ?? hash('sha256', $raw));

        return new WebhookVerificationResult(
            valid: $valid,
            provider: $this->slug(),
            idempotencyKey: $this->slug().':'.$key,
            payload: $payload,
            headers: $this->headers($request),
            eventId: $key,
            eventType: isset($payload['event']) ? (string) $payload['event'] : null,
            message: $valid ? null : 'Invalid Fincra webhook signature. Confirm the signature header against current Fincra documentation.',
        );
    }

    public function parseWebhook(array $payload): ProviderWebhookEvent
    {
        $event = strtolower((string) ($payload['event'] ?? $payload['type'] ?? ''));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $currency = Currency::tryFrom((string) ($data['currency'] ?? $data['destinationCurrency'] ?? 'NGN')) ?? Currency::NGN;
        $amount = isset($data['amount'])
            ? Money::fromDecimal((string) $data['amount'], $currency)->minor
            : null;

        $type = match (true) {
            str_contains($event, 'payout') && str_contains($event, 'success') => ProviderWebhookEvent::PAYOUT_SUCCESSFUL,
            str_contains($event, 'payout') && (str_contains($event, 'fail') || str_contains($event, 'reject')) => ProviderWebhookEvent::PAYOUT_FAILED,
            str_contains($event, 'conversion') && str_contains($event, 'success') => ProviderWebhookEvent::COLLECTION_SUCCESSFUL,
            str_contains($event, 'refund') && str_contains($event, 'success') => ProviderWebhookEvent::REFUND_SUCCESSFUL,
            str_contains($event, 'refund') => ProviderWebhookEvent::REFUND_FAILED,
            default => ProviderWebhookEvent::UNKNOWN,
        };

        return new ProviderWebhookEvent(
            type: $type,
            orderReference: (string) ($data['customerReference'] ?? $data['customer_reference'] ?? ''),
            providerTransactionId: isset($data['id']) ? (string) $data['id'] : null,
            amountMinor: $amount,
            currency: $currency,
            providerReference: isset($data['reference']) ? (string) $data['reference'] : null,
            paidAt: isset($data['createdAt']) ? (string) $data['createdAt'] : null,
            reason: isset($data['message']) ? (string) $data['message'] : null,
            raw: $payload,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function authHeaders(): array
    {
        return ['api-key' => (string) ($this->config['api_key'] ?? '')];
    }

    /**
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    private function unwrap(array $response): array
    {
        $data = $response['data'] ?? $response;

        if (is_array($data) && isset($data['data']) && is_array($data['data'])) {
            $data = $data['data'];
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function findRate(array $data): string
    {
        foreach (['rate', 'exchangeRate', 'conversionRate', 'quotedRate'] as $key) {
            if (isset($data[$key]) && is_numeric($data[$key])) {
                return (string) $data[$key];
            }
        }

        if (is_array($data['quote'] ?? null) && isset($data['quote']['rate']) && is_numeric($data['quote']['rate'])) {
            return (string) $data['quote']['rate'];
        }

        throw new PaymentProviderException('Fincra did not return an executable rate in the documented quote response.');
    }

    private function mapStatus(string $status): PayoutStatus
    {
        return match (strtolower($status)) {
            'successful', 'success', 'completed', 'paid', 'settled' => PayoutStatus::Successful,
            'failed', 'rejected', 'declined' => PayoutStatus::Failed,
            'reversed' => PayoutStatus::Reversed,
            'pending', 'processing', 'initiated', 'queued', 'new' => PayoutStatus::Processing,
            default => PayoutStatus::Unknown,
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'NARA';
        $last = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : 'Beneficiary';

        return [$first, $last];
    }

    /**
     * @return array<string, string>
     */
    private function headers(Request $request): array
    {
        return collect($request->headers->all())
            ->map(fn (array $values): string => (string) ($values[0] ?? ''))
            ->only(['x-fincra-signature', 'content-type', 'user-agent'])
            ->all();
    }
}
