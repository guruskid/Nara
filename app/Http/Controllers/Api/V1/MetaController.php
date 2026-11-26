<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Currency;
use App\Enums\ProviderCapability;
use App\Http\Controllers\Controller;
use App\Models\Bank;
use App\Services\Payments\PaymentProviderManager;
use App\Services\SettingService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    public function currencies(SettingService $settings, PaymentProviderManager $providers): JsonResponse
    {
        $currencies = [];

        foreach ($settings->collectionCurrencies() as $currency) {
            if (! $providers->supportsCollection($currency)) {
                continue;
            }

            $provider = $providers->forCollection($currency);
            $limits = $settings->limits($currency);

            $currencies[] = [
                'code' => $currency->value,
                'name' => $currency->label(),
                'country' => $currency->country(),
                'symbol' => $currency->symbol(),
                'precision' => $currency->precision(),
                'settlement_currency' => Currency::NGN->value,
                'minimum' => Money::fromMinor($limits['min_minor'], $currency)->toDecimal(),
                'maximum' => Money::fromMinor($limits['max_minor'], $currency)->toDecimal(),
                'supports_open_amount' => $provider->capabilities()->supports(ProviderCapability::OpenAmount),
                'provider' => $provider->slug(),
                'sandbox' => $provider->isSandbox(),
            ];
        }

        return response()->json(['data' => $currencies]);
    }

    public function banks(): JsonResponse
    {
        $banks = Bank::query()
            ->where('country', 'NG')
            ->where('active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Bank $bank): array => [
                'name' => $bank->name,
                'code' => $bank->code,
                'country' => $bank->country,
                'currency' => $bank->currency->value,
            ]);

        return response()->json(['data' => $banks]);
    }

    public function sandboxRates(): JsonResponse
    {
        abort_if(app()->environment('production'), 404);

        return response()->json([
            'data' => config('nara.sandbox.rates', []),
            'warning' => 'Test-only reference rates. Not executable production rates.',
        ]);
    }
}
