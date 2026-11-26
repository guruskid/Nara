<?php

namespace App\Http\Controllers\Public;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\AmountRequest;
use App\Http\Requests\Public\CreateOrderRequest;
use App\Http\Requests\Public\SelectCurrencyRequest;
use App\Http\Requests\Public\VerifyBeneficiaryRequest;
use App\Models\Bank;
use App\Services\Beneficiaries\BeneficiaryService;
use App\Services\Conversions\PricingService;
use App\Services\Orders\OrderService;
use App\Services\Orders\OrderWizard;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\PaymentProviderManager;
use App\Services\SettingService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderWizardController extends Controller
{
    public function __construct(
        private readonly OrderWizard $wizard,
        private readonly SettingService $settings,
        private readonly BeneficiaryService $beneficiaries,
        private readonly PricingService $pricing,
        private readonly OrderService $orders,
        private readonly PaymentProviderManager $providers,
    ) {}

    public function start(Request $request): View|RedirectResponse
    {
        if ($request->boolean('new')) {
            $this->wizard->clear();
        }

        if ($this->wizard->has('collection_currency')) {
            return redirect()->route('create.amount');
        }

        return view('orders.create.currency', [
            'currencies' => collect($this->settings->collectionCurrencies())
                ->filter(fn (Currency $currency): bool => $this->providers->supportsCollection($currency))
                ->values(),
            'usdEnabled' => $this->settings->usdCollectionsEnabled(),
        ]);
    }

    public function storeCurrency(SelectCurrencyRequest $request): RedirectResponse
    {
        $currency = Currency::from($request->validated('collection_currency'));

        if (! $this->settings->isCurrencyEnabled($currency) || ! $this->providers->supportsCollection($currency)) {
            throw ValidationException::withMessages([
                'collection_currency' => 'This currency is not available for collection with the enabled providers.',
            ]);
        }

        $this->wizard->clear();
        $this->wizard->merge([
            'collection_currency' => $currency->value,
            'settlement_currency' => Currency::NGN->value,
            'started_at' => now()->toIso8601String(),
        ]);

        return redirect()->route('create.amount');
    }

    public function amount(): View|RedirectResponse
    {
        if (! $this->wizard->has('collection_currency')) {
            return redirect()->route('create.start');
        }

        $currency = Currency::from((string) $this->wizard->get('collection_currency'));

        return view('orders.create.amount', [
            'collectionCurrency' => $currency,
            'settlementCurrency' => Currency::from((string) $this->wizard->get('settlement_currency')),
            'limits' => $this->settings->limits($currency),
            'expiryOptions' => $this->settings->expiryOptions(),
            'defaultExpiry' => (int) $this->wizard->get('expiry_minutes', $this->settings->defaultExpiryMinutes()),
            'amount' => $this->wizard->get('amount'),
            'isOpenAmount' => (bool) $this->wizard->get('is_open_amount', false),
        ]);
    }

    public function storeAmount(AmountRequest $request): RedirectResponse
    {
        if (! $this->wizard->has('collection_currency')) {
            return redirect()->route('create.start');
        }

        $currency = Currency::from((string) $this->wizard->get('collection_currency'));
        $rawAmount = $request->validated('amount');
        $isOpenAmount = blank($rawAmount);
        try {
            $amount = $isOpenAmount ? null : Money::fromDecimal((string) $rawAmount, $currency);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['amount' => $exception->getMessage()]);
        }

        if ($amount !== null) {
            $this->orders->assertWithinLimits($amount);
        }

        $expiry = (int) $request->validated('expiry_minutes');

        if (! in_array($expiry, $this->settings->expiryOptions(), true)) {
            throw ValidationException::withMessages(['expiry_minutes' => 'Select a valid expiry period.']);
        }

        $this->wizard->merge([
            'amount' => $amount?->toDecimal(),
            'is_open_amount' => $isOpenAmount,
            'expiry_minutes' => $expiry,
        ]);
        $this->wizard->resetVerification();

        return redirect()->route('create.beneficiary');
    }

    public function beneficiary(): View|RedirectResponse
    {
        if (! $this->wizard->has('collection_currency') || ! array_key_exists('amount', $this->wizard->draft())) {
            return redirect()->route('create.start');
        }

        $currency = Currency::from((string) $this->wizard->get('collection_currency'));

        return view('orders.create.beneficiary', [
            'collectionCurrency' => $currency,
            'banks' => Bank::query()->where('country', 'NG')->where('active', true)->orderBy('sort_order')->orderBy('name')->get(),
            'draft' => $this->wizard->draft(),
        ]);
    }

    public function verifyBeneficiary(VerifyBeneficiaryRequest $request): RedirectResponse
    {
        $currency = Currency::from((string) $this->wizard->get('collection_currency', 'NGN'));
        $bank = Bank::query()->where('code', $request->validated('bank_code'))->where('active', true)->first();

        if ($bank === null) {
            throw ValidationException::withMessages(['bank_code' => 'Select a supported bank.']);
        }

        try {
            $beneficiary = $this->beneficiaries->verifyAndStore([
                'bank_code' => $bank->code,
                'bank_name' => $bank->name,
                'account_number' => $request->validated('account_number'),
                'country' => 'NG',
            ], $currency);
        } catch (PaymentProviderException $exception) {
            throw ValidationException::withMessages([
                'account_number' => 'Bank verification is temporarily unavailable. '.$exception->getMessage(),
            ]);
        }

        $this->wizard->merge([
            'bank_code' => $bank->code,
            'bank_name' => $bank->name,
            'account_number' => $beneficiary->accountNumber(),
            'account_name' => $beneficiary->account_name,
            'verification_provider' => $beneficiary->verification_provider,
            'verified_at' => now()->toIso8601String(),
            'creator_name' => $request->validated('creator_name'),
            'creator_email' => mb_strtolower($request->validated('creator_email')),
            'creator_phone' => $request->validated('creator_phone'),
            'customer_note' => $request->validated('customer_note'),
        ]);

        return redirect()->route('create.review');
    }

    public function validateBeneficiary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank_code' => ['required', 'string', 'max:20'],
            'account_number' => ['required', 'digits:10'],
        ]);

        $currency = Currency::from((string) $this->wizard->get('collection_currency', 'NGN'));

        try {
            $verified = $this->beneficiaries->verifyDetails(
                bankCode: (string) $validated['bank_code'],
                accountNumber: (string) $validated['account_number'],
                currency: $currency,
            );
        } catch (ValidationException $exception) {
            return response()->json([
                'verified' => false,
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (PaymentProviderException $exception) {
            return response()->json([
                'verified' => false,
                'message' => 'Bank verification is temporarily unavailable. Please try again.',
            ], 503);
        }

        return response()->json([
            'verified' => true,
            'bank_name' => $verified['bank']->name,
            'bank_code' => $verified['bank']->code,
            'account_name' => $verified['account_name'],
            'account_number_last4' => substr($verified['account_number'], -4),
            'message' => 'Bank account verified.',
        ])->header('Cache-Control', 'no-store');
    }

    public function review(): View|RedirectResponse
    {
        if (! $this->wizard->has('collection_currency', 'account_name', 'bank_code') || ! array_key_exists('amount', $this->wizard->draft())) {
            return redirect()->route('create.start');
        }

        $collectionCurrency = Currency::from((string) $this->wizard->get('collection_currency'));
        $settlementCurrency = Currency::from((string) $this->wizard->get('settlement_currency'));
        $amount = blank($this->wizard->get('amount')) ? null : Money::fromDecimal((string) $this->wizard->get('amount'), $collectionCurrency);

        try {
            $estimate = $amount === null
                ? $this->pricing->openEstimate($collectionCurrency, $settlementCurrency)
                : $this->pricing->estimate($collectionCurrency, $settlementCurrency, $amount);
        } catch (PaymentProviderException $exception) {
            return redirect()->route('create.beneficiary')->withErrors([
                'amount' => 'We could not obtain a conversion quote: '.$exception->getMessage(),
            ]);
        }

        return view('orders.create.review', [
            'draft' => $this->wizard->draft(),
            'amount' => $amount,
            'isOpenAmount' => $amount === null,
            'collectionCurrency' => $collectionCurrency,
            'settlementCurrency' => $settlementCurrency,
            'estimate' => $estimate,
            'expiryLabel' => $this->settings->expiryLabel((int) $this->wizard->get('expiry_minutes')),
        ]);
    }

    public function create(CreateOrderRequest $request): RedirectResponse
    {
        if (! $this->wizard->has('collection_currency', 'account_name', 'bank_code', 'creator_email')) {
            return redirect()->route('create.start');
        }

        $draft = $this->wizard->draft();

        try {
            $result = $this->orders->create([
                'collection_currency' => (string) $draft['collection_currency'],
                'settlement_currency' => (string) $draft['settlement_currency'],
                'amount' => $draft['amount'] !== null && $draft['amount'] !== '' ? (string) $draft['amount'] : null,
                'expiry_minutes' => (int) $draft['expiry_minutes'],
                'creator_name' => (string) $draft['creator_name'],
                'creator_email' => (string) $draft['creator_email'],
                'creator_phone' => $draft['creator_phone'] ?? null,
                'customer_note' => $draft['customer_note'] ?? null,
                'bank_code' => (string) $draft['bank_code'],
                'bank_name' => (string) $draft['bank_name'],
                'account_number' => (string) $draft['account_number'],
                'terms_accepted' => true,
            ]);
        } catch (PaymentProviderException $exception) {
            return redirect()->route('create.review')->withErrors([
                'order' => 'We could not create this payment request: '.$exception->getMessage(),
            ]);
        }

        $this->wizard->clear();

        return redirect()
            ->route('orders.show', ['token' => $result->managementToken, 'created' => 1])
            ->with('order_created', true);
    }

    public function reset(): RedirectResponse
    {
        $this->wizard->clear();

        return redirect()->route('create.start')->with('status', 'Started a new payment request.');
    }
}
