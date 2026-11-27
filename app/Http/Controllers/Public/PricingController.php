<?php

namespace App\Http\Controllers\Public;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Services\Conversions\PricingPreviewService;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PricingController extends Controller
{
    public function estimate(Request $request, PricingPreviewService $pricing): JsonResponse
    {
        $validated = $request->validate([
            'currency' => ['required', 'string', Rule::in(array_column(Currency::cases(), 'value'))],
            'amount' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
        ]);

        try {
            $currency = Currency::from($validated['currency']);
            $amount = Money::fromDecimal($validated['amount'], $currency);
            $estimate = $pricing->calculate($currency, $amount);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (PaymentProviderException $exception) {
            return response()->json([
                'message' => 'A live quote is temporarily unavailable. '.$exception->getMessage(),
            ], 503);
        }

        return response()->json(['data' => $estimate])
            ->header('Cache-Control', 'no-store');
    }
}
