<?php

namespace Tests\Feature;

use App\Enums\Currency;
use App\Models\PaymentProvider;
use App\Services\Payments\DTO\QuoteRequest;
use App\Services\Payments\DTO\VirtualAccountRequest;
use App\Services\Payments\Exceptions\UnsupportedCapabilityException;
use App\Services\Payments\Providers\FincraProvider;
use App\Services\Payments\Providers\FlutterwaveProvider;
use App\Services\Payments\Providers\MonnifyProvider;
use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProviderIntegrationTest extends TestCase
{
    public function test_flutterwave_virtual_account_request_uses_documented_endpoint(): void
    {
        Http::fake([
            'https://api.flutterwave.com/v3/virtual-account-numbers' => Http::response([
                'status' => 'success',
                'message' => 'Virtual account created',
                'data' => [
                    'account_number' => '1234567890',
                    'account_name' => 'NARA / TEST',
                    'bank_name' => 'Wema Bank',
                    'order_ref' => 'NARA-FLW-TEST',
                ],
            ]),
        ]);

        $provider = new FlutterwaveProvider($this->model('flutterwave', ['ngn_virtual_account']), [
            'base_url' => 'https://api.flutterwave.com',
            'secret_key' => 'FLWSECK_TEST',
            'webhook_secret' => 'hash',
        ]);

        $result = $provider->createVirtualAccount(new VirtualAccountRequest(
            orderReference: 'NARA-FLW-TEST',
            currency: Currency::NGN,
            expectedAmount: Money::fromDecimal('1000', Currency::NGN),
            customerName: 'Robert Test',
            customerEmail: 'test@example.com',
            customerPhone: '08012345678',
            expiresAt: now()->addHour(),
        ));

        $this->assertSame('1234567890', $result->accountNumber);
        $this->assertSame('Wema Bank', $result->bankName);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.flutterwave.com/v3/virtual-account-numbers'
                && $request->hasHeader('Authorization', 'Bearer FLWSECK_TEST')
                && $request['tx_ref'] === 'NARA-FLW-TEST'
                && $request['amount'] === 1000.0;
        });
    }

    public function test_flutterwave_webhook_requires_verif_hash(): void
    {
        $provider = new FlutterwaveProvider($this->model('flutterwave', ['ngn_virtual_account']), [
            'base_url' => 'https://api.flutterwave.com',
            'secret_key' => 'secret',
            'webhook_secret' => 'expected-hash',
        ]);

        $invalid = \Illuminate\Http\Request::create('/webhooks/flutterwave', 'POST', [], [], [], [], json_encode(['event' => 'charge.completed']));
        $invalid->headers->set('verif-hash', 'wrong');
        $this->assertFalse($provider->verifyWebhook($invalid)->valid);

        $valid = \Illuminate\Http\Request::create('/webhooks/flutterwave', 'POST', [], [], [], [], json_encode(['event' => 'charge.completed']));
        $valid->headers->set('verif-hash', 'expected-hash');
        $this->assertTrue($provider->verifyWebhook($valid)->valid);
    }

    public function test_monnify_reserved_account_uses_authenticated_documented_flow(): void
    {
        Http::fake([
            'https://sandbox.monnify.com/api/v1/auth/login' => Http::response([
                'requestSuccessful' => true,
                'responseBody' => ['accessToken' => 'monnify-token', 'expiresIn' => 3600],
            ]),
            'https://sandbox.monnify.com/api/v1/bank-transfer/reserved-accounts' => Http::response([
                'requestSuccessful' => true,
                'responseBody' => [
                    'accountReference' => 'NARA-MON-TEST',
                    'accountName' => 'NARA / TEST',
                    'accounts' => [[
                        'accountNumber' => '9876543210',
                        'accountName' => 'NARA / TEST',
                        'bankName' => 'Moniepoint MFB',
                        'bankCode' => '50515',
                    ]],
                ],
            ]),
        ]);

        $provider = new MonnifyProvider($this->model('monnify', ['ngn_virtual_account', 'open_amount']), [
            'base_url' => 'https://sandbox.monnify.com',
            'api_key' => 'MK_TEST',
            'secret_key' => 'SK_TEST',
            'contract_code' => '1234567890',
            'webhook_secret' => 'SK_TEST',
            'source_account_number' => '1234567890',
        ]);

        $result = $provider->createVirtualAccount(new VirtualAccountRequest(
            orderReference: 'NARA-MON-TEST',
            currency: Currency::NGN,
            expectedAmount: null,
            customerName: 'Open Amount Customer',
            customerEmail: 'open@example.com',
            customerPhone: null,
        ));

        $this->assertSame('9876543210', $result->accountNumber);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://sandbox.monnify.com/api/v1/bank-transfer/reserved-accounts'
            && $request->hasHeader('Authorization', 'Bearer monnify-token')
            && $request['accountReference'] === 'NARA-MON-TEST'
            && $request['reservedAccountType'] === 'INVOICE');
    }

    public function test_fincra_executable_quote_is_mapped_from_documented_response(): void
    {
        Http::fake([
            'https://sandboxapi.fincra.com/quotes/generate' => Http::response([
                'status' => 'success',
                'data' => [
                    'reference' => 'QUOTE-123',
                    'rate' => 1500,
                    'expiresAt' => now()->addMinutes(10)->toIso8601String(),
                ],
            ]),
        ]);

        $provider = new FincraProvider($this->model('fincra', ['conversion']), [
            'base_url' => 'https://sandboxapi.fincra.com',
            'api_key' => 'fincra-key',
            'business_id' => 'business-1',
            'webhook_secret' => 'secret',
        ]);

        $quote = $provider->getQuote(new QuoteRequest(
            sourceCurrency: Currency::USD,
            destinationCurrency: Currency::NGN,
            amount: Money::fromDecimal('200', Currency::USD),
        ));

        $this->assertSame('QUOTE-123', $quote->providerReference);
        $this->assertSame('1500', $quote->rate);
        $this->assertSame(30_000_000, $quote->destinationAmount->minor);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://sandboxapi.fincra.com/quotes/generate'
            && $request->hasHeader('api-key', 'fincra-key')
            && $request['sourceCurrency'] === 'USD'
            && $request['destinationCurrency'] === 'NGN');
    }

    public function test_unsupported_provider_capability_returns_explicit_error(): void
    {
        $provider = new FincraProvider($this->model('fincra', ['conversion']), [
            'base_url' => 'https://sandboxapi.fincra.com',
            'api_key' => 'fincra-key',
            'business_id' => 'business-1',
        ]);

        $this->expectException(UnsupportedCapabilityException::class);

        $provider->createVirtualAccount(new VirtualAccountRequest(
            orderReference: 'NARA-FINCRA',
            currency: Currency::NGN,
            expectedAmount: Money::fromDecimal('1000', Currency::NGN),
            customerName: 'Test',
            customerEmail: 'test@example.com',
            customerPhone: null,
        ));
    }

    /**
     * @param  array<int, string>  $capabilities
     */
    private function model(string $slug, array $capabilities): PaymentProvider
    {
        return new PaymentProvider([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'driver' => 'test',
            'enabled' => true,
            'mode' => 'sandbox',
            'capabilities' => $capabilities,
            'collection_currencies' => $slug === 'fincra' ? [] : ['NGN'],
            'supports_usd' => false,
        ]);
    }
}
