<?php

namespace App\Services\Conversions;

use App\Enums\Currency;
use App\Models\CurrencyConversion;
use App\Models\CurrencyQuote;
use App\Models\PaymentOrder;
use App\Services\Payments\DTO\ConversionRequest;
use App\Services\Payments\DTO\QuoteRequest;
use App\Services\Payments\Exceptions\UnsupportedCapabilityException;
use App\Services\Payments\PaymentProviderManager;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class CurrencyConversionService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
    ) {}

    public function requestQuote(Money $source, Currency $destination, ?int $orderId = null): CurrencyQuote
    {
        if ($source->currency === $destination) {
            throw new \InvalidArgumentException('Source and destination currencies must differ.');
        }

        $provider = $this->providers->forConversion();

        $result = $provider->getQuote(new QuoteRequest(
            sourceCurrency: $source->currency,
            destinationCurrency: $destination,
            amount: $source,
            transactionType: 'conversion',
            action: 'send',
        ));

        return CurrencyQuote::create([
            'payment_order_id' => $orderId,
            'provider' => $provider->slug(),
            'source_currency' => $source->currency->value,
            'destination_currency' => $destination->value,
            'source_amount_minor' => $source->minor,
            'destination_amount_minor' => $result->destinationAmount->minor,
            'rate' => $result->rate,
            'provider_fee_minor' => $result->fee->minor,
            'provider_fee_currency' => $result->fee->currency->value,
            'provider_reference' => $result->providerReference,
            'status' => 'active',
            'expires_at' => $result->expiresAt,
            'payload' => $result->raw,
        ]);
    }

    public function latestUsableQuote(PaymentOrder $order): ?CurrencyQuote
    {
        return $order->quotes()
            ->where('status', 'active')
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->latest('id')
            ->first();
    }

    public function executeForOrder(PaymentOrder $order, Money $sourceAmount): CurrencyConversion
    {
        $existing = $order->conversions()
            ->whereIn('status', ['pending', 'processing', 'completed', 'successful'])
            ->latest('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $quote = $this->latestUsableQuote($order);

        if ($quote === null) {
            $quote = $this->requestQuote($sourceAmount, $order->settlement_currency, $order->id);
        }

        $provider = $this->providers->driver($quote->provider);

        $conversion = CurrencyConversion::create([
            'payment_order_id' => $order->id,
            'currency_quote_id' => $quote->id,
            'provider' => $quote->provider,
            'source_amount_minor' => $sourceAmount->minor,
            'source_currency' => $sourceAmount->currency->value,
            'destination_currency' => $order->settlement_currency->value,
            'quoted_rate' => $quote->rate,
            'status' => 'processing',
        ]);

        try {
            $result = $provider->executeConversion(new ConversionRequest(
                quoteReference: (string) $quote->provider_reference,
                sourceCurrency: $sourceAmount->currency,
                destinationCurrency: $order->settlement_currency,
                amount: $sourceAmount,
                idempotencyKey: 'conversion:'.$order->id,
            ));

            $conversion->update([
                'provider_reference' => $result->providerReference,
                'destination_amount_minor' => $result->destinationAmount->minor,
                'quoted_rate' => $quote->rate,
                'executed_rate' => $result->executedRate,
                'fees_minor' => $result->fee->minor,
                'status' => $result->isCompleted() ? 'completed' : ($result->isPending() ? 'pending' : 'failed'),
                'executed_at' => $result->isCompleted() ? now() : null,
                'failure_reason' => $result->isCompleted() ? null : $result->message,
                'payload' => $result->raw,
            ]);

            $quote->update(['status' => $result->isCompleted() ? 'used' : 'processing']);

            return $conversion->refresh();
        } catch (\Throwable $exception) {
            $conversion->update([
                'status' => 'failed',
                'failure_reason' => mb_substr($exception->getMessage(), 0, 1000),
            ]);

            Log::error('Currency conversion failed', [
                'order_id' => $order->id,
                'conversion_id' => $conversion->id,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function adminSummary(): array
    {
        return DB::table('currency_conversions')
            ->selectRaw('status, source_currency, destination_currency, count(*) as conversions, sum(source_amount_minor) as source_total, sum(destination_amount_minor) as destination_total')
            ->groupBy('status', 'source_currency', 'destination_currency')
            ->get()
            ->map(fn ($row): array => (array) $row)
            ->all();
    }
}
