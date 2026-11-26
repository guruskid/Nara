<?php

namespace App\Services\Payments\Contracts;

use App\Enums\Currency;
use App\Models\VirtualAccount;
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
use Illuminate\Http\Request;

interface PaymentProviderInterface
{
    public function slug(): string;

    public function name(): string;

    public function isSandbox(): bool;

    public function capabilities(): ProviderCapabilities;

    public function providerSupportsCurrency(Currency $currency): bool;

    /**
     * @return array<int, Currency>
     */
    public function supportedCollectionCurrencies(): array;

    public function createVirtualAccount(VirtualAccountRequest $request): VirtualAccountResult;

    public function verifyBankAccount(BankVerificationRequest $request): BankVerificationResult;

    public function expireVirtualAccount(VirtualAccount $account): bool;

    public function lookupCollection(string $reference): CollectionLookupResult;

    public function initiatePayout(PayoutRequest $request): PayoutResult;

    public function lookupPayout(string $reference): PayoutResult;

    public function getQuote(QuoteRequest $request): QuoteResult;

    public function executeConversion(ConversionRequest $request): ConversionResult;

    public function refund(RefundRequest $request): RefundResult;

    public function verifyWebhook(Request $request): WebhookVerificationResult;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseWebhook(array $payload): ProviderWebhookEvent;
}
