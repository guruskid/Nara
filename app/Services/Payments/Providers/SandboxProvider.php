<?php

namespace App\Services\Payments\Providers;

use App\Enums\Currency;
use App\Enums\PayoutStatus;
use App\Enums\ProviderCapability;
use App\Models\Collection;
use App\Models\PaymentOrder;
use App\Models\VirtualAccount;
use App\Models\WebhookEvent;
use App\Services\Payments\DTO\BankVerificationRequest;
use App\Services\Payments\DTO\BankVerificationResult;
use App\Services\Payments\DTO\CollectionLookupResult;
use App\Services\Payments\DTO\ConversionRequest;
use App\Services\Payments\DTO\ConversionResult;
use App\Services\Payments\DTO\PayoutRequest;
use App\Services\Payments\DTO\PayoutResult;
use App\Services\Payments\DTO\ProviderCapabilities;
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
use App\Support\SecureToken;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Explicit test-only provider used for local development and automated tests.
 *
 * It never runs when the application is in production. Account numbers are
 * prefixed with a reserved test range and every surface labels them as sandbox.
 */
final class SandboxProvider extends AbstractProvider
{
    public function isSandbox(): bool
    {
        return true;
    }

    public function capabilities(): ProviderCapabilities
    {
        return new ProviderCapabilities($this->slug(), ProviderCapability::cases(), true);
    }

    public function createVirtualAccount(VirtualAccountRequest $request): VirtualAccountResult
    {
        $this->assertAvailable();

        $prefix = match ($request->currency) {
            Currency::NGN => '90',
            Currency::USD => '88',
            default => '70',
        };

        $digits = substr(hash('sha256', $request->orderReference.$request->currency->value.Str::random(8)), 0, 8);
        $accountNumber = $prefix.str_pad((string) (hexdec($digits) % 100000000), 8, '0', STR_PAD_LEFT);

        return new VirtualAccountResult(
            accountNumber: $accountNumber,
            accountName: 'NARA SANDBOX / '.strtoupper($request->customerName),
            bankName: 'NARA Sandbox Bank ('.$request->currency->value.')',
            bankCode: '000000',
            providerReference: 'SBX-'.$request->orderReference,
            expiresAt: $request->expiresAt,
            instructions: [
                'This is a SANDBOX account. No real money can be sent to it.',
                $request->expectedAmount !== null
                    ? sprintf('Transfer exactly %s to the sandbox account.', $request->expectedAmount->format())
                    : 'Transfer any amount. The paid amount is recorded when the sandbox event is processed.',
                'Use the sandbox payment simulator to post a test webhook.',
            ],
            raw: ['sandbox' => true, 'order_reference' => $request->orderReference],
        );
    }

    public function verifyBankAccount(BankVerificationRequest $request): BankVerificationResult
    {
        $this->assertAvailable();

        $number = $request->accountNumber;

        if (strlen($number) !== 10 || ! ctype_digit($number) || str_starts_with($number, '000')) {
            return new BankVerificationResult(false, null, null, 'The sandbox resolver rejected this account number.');
        }

        return new BankVerificationResult(
            verified: true,
            accountName: 'SANDBOX '.strtoupper(substr($request->bankName, 0, 12)).' BENEFICIARY',
            providerReference: 'SBXV-'.substr(hash('sha256', $request->bankCode.$number), 0, 12),
            message: 'Sandbox verification only. Not a real name enquiry.',
            raw: ['sandbox' => true],
        );
    }

    public function expireVirtualAccount(VirtualAccount $account): bool
    {
        $this->assertAvailable();

        return true;
    }

    public function lookupCollection(string $reference): CollectionLookupResult
    {
        $this->assertAvailable();

        $collection = Collection::query()
            ->where('provider', $this->slug())
            ->where(function ($query) use ($reference): void {
                $query->where('provider_reference', $reference)
                    ->orWhere('provider_transaction_id', $reference)
                    ->orWhere('transaction_reference', $reference);
            })
            ->latest('id')
            ->first();

        if ($collection !== null) {
            return new CollectionLookupResult(
                status: CollectionLookupResult::STATUS_SUCCESSFUL,
                currency: $collection->currency->value,
                amountMinor: (int) $collection->amount_minor,
                transactionId: $collection->provider_transaction_id,
                reference: $collection->provider_reference,
                paidAt: $collection->paid_at?->toIso8601String(),
                message: 'Sandbox lookup matched a posted sandbox payment event.',
                raw: ['sandbox' => true, 'collection_id' => $collection->id],
            );
        }

        $webhook = WebhookEvent::query()
            ->where('provider', $this->slug())
            ->where('signature_valid', true)
            ->whereIn('status', ['received', 'processing', 'processed'])
            ->latest('id')
            ->get()
            ->first(function (WebhookEvent $event) use ($reference): bool {
                $orderReference = (string) ($event->payload['order_reference'] ?? '');
                $providerOrderReference = str_starts_with($reference, 'SBX-')
                    ? substr($reference, 4)
                    : $reference;

                return $orderReference === $reference
                    || $orderReference === $providerOrderReference
                    || (string) ($event->payload['provider_reference'] ?? '') === $reference
                    || (string) ($event->payload['transaction_id'] ?? '') === $reference;
            });

        if ($webhook !== null) {
            $payload = $webhook->payload ?? [];

            return new CollectionLookupResult(
                status: CollectionLookupResult::STATUS_SUCCESSFUL,
                currency: (string) ($payload['currency'] ?? 'NGN'),
                amountMinor: (int) ($payload['amount_minor'] ?? 0),
                transactionId: isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
                reference: isset($payload['provider_reference']) ? (string) $payload['provider_reference'] : $reference,
                paidAt: isset($payload['paid_at']) ? (string) $payload['paid_at'] : null,
                message: 'Sandbox lookup matched a signed sandbox payment event awaiting queue processing.',
                raw: ['sandbox' => true, 'webhook_event_id' => $webhook->id],
            );
        }

        return new CollectionLookupResult(
            status: CollectionLookupResult::STATUS_PENDING,
            currency: 'NGN',
            amountMinor: 0,
            transactionId: null,
            reference: $reference,
            message: 'Sandbox lookup does not infer payments. Post a signed sandbox webhook instead.',
            raw: ['sandbox' => true],
        );
    }

    public function initiatePayout(PayoutRequest $request): PayoutResult
    {
        $this->assertAvailable();

        return new PayoutResult(
            status: PayoutStatus::Processing,
            providerReference: 'SBXP-'.$request->reference,
            amount: $request->amount,
            message: 'Sandbox payout queued. Verify status to complete the sandbox flow.',
            raw: ['sandbox' => true, 'idempotency_key' => $request->idempotencyKey],
        );
    }

    public function lookupPayout(string $reference): PayoutResult
    {
        $this->assertAvailable();

        return new PayoutResult(
            status: PayoutStatus::Successful,
            providerReference: $reference,
            amount: Money::zero(Currency::NGN),
            message: 'Sandbox payout considered successful.',
            raw: ['sandbox' => true],
        );
    }

    public function getQuote(QuoteRequest $request): QuoteResult
    {
        $this->assertAvailable();

        if ($request->destinationCurrency !== Currency::NGN || $request->sourceCurrency === Currency::NGN) {
            throw new PaymentProviderException('The sandbox quote engine supports non-NGN collections to NGN only.');
        }

        $rate = $this->sandboxRate($request->sourceCurrency);
        $destination = $request->amount->convert($rate, Currency::NGN);
        $fee = $destination->percentage(50);

        return new QuoteResult(
            rate: $rate,
            destinationAmount: $destination->subtract($fee),
            fee: $fee,
            providerReference: 'SBXQ-'.strtoupper(Str::random(12)),
            expiresAt: now()->addMinutes(10),
            raw: ['sandbox' => true, 'quoted_gross_minor' => $destination->minor],
        );
    }

    public function executeConversion(ConversionRequest $request): ConversionResult
    {
        $this->assertAvailable();

        return new ConversionResult(
            status: 'completed',
            providerReference: $request->quoteReference,
            sourceAmount: $request->amount,
            destinationAmount: $request->amount->convert($this->sandboxRate($request->sourceCurrency), $request->destinationCurrency),
            executedRate: $this->sandboxRate($request->sourceCurrency),
            fee: Money::zero($request->destinationCurrency),
            raw: ['sandbox' => true],
        );
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $this->assertAvailable();

        return new RefundResult('successful', 'SBXR-'.$request->reference, $request->amount, ['sandbox' => true]);
    }

    public function verifyWebhook(Request $request): WebhookVerificationResult
    {
        $this->assertAvailable();

        $raw = $request->getContent();
        $signature = (string) $request->header('X-Nara-Sandbox-Signature', '');
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        $expected = hash_hmac('sha256', $raw, $secret);

        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];
        $valid = $secret !== '' && $signature !== '' && hash_equals($expected, $signature);

        return new WebhookVerificationResult(
            valid: $valid,
            provider: $this->slug(),
            idempotencyKey: (string) ($payload['event_id'] ?? hash('sha256', $raw)),
            payload: $payload,
            headers: $this->headers($request),
            eventId: isset($payload['event_id']) ? (string) $payload['event_id'] : null,
            eventType: isset($payload['type']) ? (string) $payload['type'] : null,
            message: $valid ? null : 'Invalid sandbox webhook signature.',
        );
    }

    public function parseWebhook(array $payload): ProviderWebhookEvent
    {
        $type = match ($payload['type'] ?? null) {
            'collection.successful' => ProviderWebhookEvent::COLLECTION_SUCCESSFUL,
            'collection.failed' => ProviderWebhookEvent::COLLECTION_FAILED,
            'payout.successful' => ProviderWebhookEvent::PAYOUT_SUCCESSFUL,
            'payout.failed' => ProviderWebhookEvent::PAYOUT_FAILED,
            default => ProviderWebhookEvent::UNKNOWN,
        };

        return new ProviderWebhookEvent(
            type: $type,
            orderReference: (string) ($payload['order_reference'] ?? $payload['reference'] ?? ''),
            providerTransactionId: isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
            amountMinor: isset($payload['amount_minor']) ? (int) $payload['amount_minor'] : null,
            currency: isset($payload['currency']) ? Currency::tryFrom((string) $payload['currency']) : null,
            providerReference: isset($payload['provider_reference']) ? (string) $payload['provider_reference'] : null,
            paidAt: isset($payload['paid_at']) ? (string) $payload['paid_at'] : null,
            reason: isset($payload['reason']) ? (string) $payload['reason'] : null,
            raw: $payload,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function authHeaders(): array
    {
        return ['X-NARA-Provider' => 'sandbox'];
    }

    private function sandboxRate(Currency $source): string
    {
        $rates = (array) config('nara.sandbox.rates', []);

        return (string) ($rates[$source->value] ?? $this->config['ngn_settlement_rate'] ?? '1500.00000000');
    }

    private function assertAvailable(): void
    {
        if (app()->environment('production')) {
            throw new PaymentProviderException('The sandbox provider is disabled in production.');
        }

        if (! config('nara.sandbox.enabled', true)) {
            throw new PaymentProviderException('The sandbox provider is disabled for this environment.');
        }
    }

    /**
     * @return array<string, string>
     */
    private function headers(Request $request): array
    {
        return collect($request->headers->all())
            ->map(fn (array $values): string => (string) ($values[0] ?? ''))
            ->only(['x-nara-sandbox-signature', 'content-type', 'user-agent'])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function sandboxWebhookPayload(
        string $type,
        string $orderReference,
        int $amountMinor,
        Currency $currency,
        ?string $transactionId = null,
    ): array {
        $payload = [
            'event_id' => 'sbx_'.SecureToken::generate(16),
            'type' => $type,
            'order_reference' => $orderReference,
            'transaction_id' => $transactionId ?: 'sbxtxn_'.SecureToken::generate(12),
            'amount_minor' => $amountMinor,
            'currency' => $currency->value,
            'provider_reference' => 'SBX-'.$orderReference,
            'paid_at' => now()->toIso8601String(),
        ];

        $order = PaymentOrder::query()
            ->where('public_reference', $orderReference)
            ->first();

        $account = $order?->virtualAccounts()->latest('id')->first();

        if ($account !== null) {
            $payload['account_number'] = $account->accountNumber();
            $payload['bank_code'] = $account->bank_code;
        }

        return $payload;
    }
}
