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

/**
 * Flutterwave v3 integration.
 *
 * Documented endpoints:
 *  - POST /v3/virtual-account-numbers
 *  - GET  /v3/virtual-account-numbers/{order_ref}
 *  - POST /v3/accounts/resolve
 *  - POST /v3/transfers
 *  - GET  /v3/transfers/{id}
 *  - POST /v3/refunds
 */
final class FlutterwaveProvider extends AbstractProvider
{
    public function createVirtualAccount(VirtualAccountRequest $request): VirtualAccountResult
    {
        if ($request->currency !== Currency::NGN || ! $this->capabilities()->supports(ProviderCapability::NgnVirtualAccount)) {
            $this->unsupported(ProviderCapability::NgnVirtualAccount);
        }

        if ($request->expectedAmount === null) {
            $this->unsupported(ProviderCapability::OpenAmount);
        }

        $this->requireConfig('secret_key');

        [$firstName, $lastName] = $this->splitName($request->customerName);

        $response = $this->post('/v3/virtual-account-numbers', [
            'email' => $request->customerEmail ?: 'payer@'.$this->brandDomain(),
            'is_permanent' => false,
            'tx_ref' => $request->orderReference,
            'phonenumber' => $request->customerPhone,
            'firstname' => $firstName,
            'lastname' => $lastName,
            'narration' => mb_substr($request->narration ?: $request->customerName, 0, 100),
            'amount' => (float) $request->expectedAmount->toDecimal(),
            'currency' => $request->currency->value,
        ]);

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        if (empty($data['account_number'])) {
            throw new PaymentProviderException('Flutterwave did not return a virtual account number.', $response);
        }

        return new VirtualAccountResult(
            accountNumber: (string) $data['account_number'],
            accountName: (string) ($data['account_name'] ?? $request->customerName),
            bankName: (string) ($data['bank_name'] ?? 'Flutterwave partner bank'),
            bankCode: null,
            providerReference: (string) ($data['order_ref'] ?? $request->orderReference),
            expiresAt: $request->expiresAt,
            instructions: [
                sprintf('Transfer exactly %s to the account shown.', $request->expectedAmount->format()),
                'Use the order reference as your transfer narration where your bank allows it.',
                'Flutterwave does not enforce NARA order expiry at the account level; NARA reconciles late transfers.',
            ],
            raw: $response,
        );
    }

    public function verifyBankAccount(BankVerificationRequest $request): BankVerificationResult
    {
        $this->requireConfig('secret_key');

        $response = $this->post('/v3/accounts/resolve', [
            'account_number' => $request->accountNumber,
            'account_bank' => $request->bankCode,
        ]);

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $name = $data['account_name'] ?? null;

        if (! is_string($name) || $name === '') {
            return new BankVerificationResult(false, null, null, 'Flutterwave could not resolve this account.', $response);
        }

        return new BankVerificationResult(true, $name, null, null, $response);
    }

    public function expireVirtualAccount(VirtualAccount $account): bool
    {
        $this->unsupported(ProviderCapability::ExpireVirtualAccount);
    }

    public function lookupCollection(string $reference): CollectionLookupResult
    {
        $this->requireConfig('secret_key');

        $response = $this->get('/v3/virtual-account-numbers/'.rawurlencode($reference));
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $status = strtolower((string) ($data['status'] ?? $data['account_status'] ?? 'pending'));
        $currency = Currency::tryFrom((string) ($data['currency'] ?? 'NGN')) ?? Currency::NGN;
        $amount = Money::fromDecimal((string) ($data['amount'] ?? '0'), $currency);

        $lookupStatus = match ($status) {
            'successful', 'success', 'paid', 'completed' => CollectionLookupResult::STATUS_SUCCESSFUL,
            'failed', 'cancelled' => CollectionLookupResult::STATUS_FAILED,
            default => CollectionLookupResult::STATUS_PENDING,
        };

        return new CollectionLookupResult(
            status: $lookupStatus,
            currency: $currency->value,
            amountMinor: $amount->minor,
            transactionId: isset($data['id']) ? (string) $data['id'] : null,
            reference: $reference,
            paidAt: null,
            message: $response['message'] ?? null,
            raw: $response,
        );
    }

    public function initiatePayout(PayoutRequest $request): PayoutResult
    {
        $this->requireConfig('secret_key');

        $response = $this->post('/v3/transfers', [
            'account_bank' => $request->bankCode,
            'account_number' => $request->accountNumber,
            'amount' => (float) $request->amount->toDecimal(),
            'narration' => mb_substr($request->narration, 0, 100),
            'currency' => $request->currency->value,
            'reference' => $request->reference,
            'beneficiary_name' => $request->accountName,
            'meta' => ['idempotency_key' => $request->idempotencyKey] + $request->metadata,
        ]);

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $status = $this->mapPayoutStatus((string) ($data['status'] ?? 'NEW'));

        if ($status === PayoutStatus::Failed) {
            throw new PaymentProviderException('Flutterwave rejected the payout: '.($response['message'] ?? 'unknown error'), $response);
        }

        return new PayoutResult(
            status: $status,
            providerReference: (string) ($data['id'] ?? $request->reference),
            amount: $request->amount,
            message: $response['message'] ?? null,
            providerFee: isset($data['fee']) ? (string) $data['fee'] : null,
            raw: $response,
        );
    }

    public function lookupPayout(string $reference): PayoutResult
    {
        $this->requireConfig('secret_key');

        $response = $this->get('/v3/transfers/'.rawurlencode($reference));
        $data = is_array($response['data'] ?? null) ? $response['data'] : [];
        $status = $this->mapPayoutStatus((string) ($data['status'] ?? 'UNKNOWN'));
        $currency = Currency::tryFrom((string) ($data['currency'] ?? 'NGN')) ?? Currency::NGN;
        $amount = Money::fromDecimal((string) ($data['amount'] ?? '0'), $currency);

        return new PayoutResult(
            status: $status,
            providerReference: (string) ($data['id'] ?? $reference),
            amount: $amount,
            message: $response['message'] ?? null,
            providerFee: isset($data['fee']) ? (string) $data['fee'] : null,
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
        $this->requireConfig('secret_key');

        $response = $this->post('/v3/refunds', [
            'id' => $request->providerTransactionId,
            'amount' => (float) $request->amount->toDecimal(),
            'reason' => mb_substr($request->reason, 0, 200),
        ]);

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        return new RefundResult(
            status: strtolower((string) ($data['status'] ?? 'pending')),
            providerReference: (string) ($data['id'] ?? $request->reference),
            amount: $request->amount,
            raw: $response,
            message: $response['message'] ?? null,
        );
    }

    public function verifyWebhook(Request $request): WebhookVerificationResult
    {
        $raw = $request->getContent();
        $expected = (string) ($this->config['webhook_secret'] ?? '');
        $signature = (string) $request->header('verif-hash', '');
        $valid = $expected !== '' && $signature !== '' && hash_equals($expected, $signature);
        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $key = (string) ($data['id'] ?? $data['tx_ref'] ?? hash('sha256', $raw));

        return new WebhookVerificationResult(
            valid: $valid,
            provider: $this->slug(),
            idempotencyKey: $this->slug().':'.($payload['event'] ?? 'event').':'.$key,
            payload: $payload,
            headers: $this->headers($request),
            eventId: $key,
            eventType: isset($payload['event']) ? (string) $payload['event'] : null,
            message: $valid ? null : 'Invalid Flutterwave verif-hash.',
        );
    }

    public function parseWebhook(array $payload): ProviderWebhookEvent
    {
        $event = (string) ($payload['event'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $currency = Currency::tryFrom((string) ($data['currency'] ?? 'NGN')) ?? Currency::NGN;
        $amount = isset($data['amount'])
            ? Money::fromDecimal((string) $data['amount'], $currency)->minor
            : null;
        $status = strtolower((string) ($data['status'] ?? ''));

        $type = match (true) {
            $event === 'charge.completed' && $status === 'successful' => ProviderWebhookEvent::COLLECTION_SUCCESSFUL,
            $event === 'charge.completed' => ProviderWebhookEvent::COLLECTION_FAILED,
            $event === 'transfer.completed' && in_array($status, ['successful', 'success'], true) => ProviderWebhookEvent::PAYOUT_SUCCESSFUL,
            $event === 'transfer.completed' => ProviderWebhookEvent::PAYOUT_FAILED,
            $event === 'refund.completed' && in_array($status, ['successful', 'completed'], true) => ProviderWebhookEvent::REFUND_SUCCESSFUL,
            $event === 'refund.completed' => ProviderWebhookEvent::REFUND_FAILED,
            default => ProviderWebhookEvent::UNKNOWN,
        };

        $reference = $event === 'transfer.completed'
            ? (string) ($data['reference'] ?? '')
            : (string) ($data['tx_ref'] ?? $data['txRef'] ?? '');

        return new ProviderWebhookEvent(
            type: $type,
            orderReference: $reference,
            providerTransactionId: isset($data['id']) ? (string) $data['id'] : null,
            amountMinor: $amount,
            currency: $currency,
            providerReference: isset($data['flw_ref']) ? (string) $data['flw_ref'] : (isset($data['reference']) ? (string) $data['reference'] : null),
            paidAt: isset($data['created_at']) ? (string) $data['created_at'] : null,
            reason: isset($data['processor_response']) ? (string) $data['processor_response'] : null,
            raw: $payload,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function authHeaders(): array
    {
        return ['Authorization' => 'Bearer '.(string) ($this->config['secret_key'] ?? '')];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? 'NARA';
        $last = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : 'Customer';

        return [$first, $last];
    }

    private function mapPayoutStatus(string $status): PayoutStatus
    {
        return match (strtoupper($status)) {
            'SUCCESSFUL', 'SUCCESS', 'COMPLETED' => PayoutStatus::Successful,
            'FAILED', 'REJECTED' => PayoutStatus::Failed,
            'REVERSED' => PayoutStatus::Reversed,
            'NEW', 'PENDING', 'PROCESSING', 'QUEUED' => PayoutStatus::Processing,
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
            ->only(['verif-hash', 'content-type', 'user-agent'])
            ->all();
    }
}
