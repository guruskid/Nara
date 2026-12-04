<?php

namespace App\Http\Controllers\Public;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\ContactRequest;
use App\Models\PaymentOrder;
use App\Services\Payments\PaymentProviderManager;
use App\Services\SettingService;
use App\Support\OrderTracker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(private readonly SettingService $settings) {}

    public function home(): View
    {
        return view('public.home', [
            'expiryOptions' => $this->settings->expiryOptions(),
            'usdEnabled' => $this->settings->usdCollectionsEnabled(),
        ]);
    }

    public function howItWorks(): View
    {
        return view('public.how-it-works');
    }

    public function ngn(): View
    {
        return view('public.ngn', [
            'limits' => $this->settings->limits(Currency::NGN),
            'expiryOptions' => $this->settings->expiryOptions(),
        ]);
    }

    public function usd(): View
    {
        return view('public.usd', [
            'usdEnabled' => $this->settings->usdCollectionsEnabled(),
            'limits' => $this->settings->limits(Currency::USD),
        ]);
    }

    public function pricing(PaymentProviderManager $providers): View
    {
        $currencies = collect($this->settings->collectionCurrencies())
            ->filter(fn ($currency): bool => $providers->supportsCollection($currency))
            ->values();

        return view('public.pricing', [
            'currencies' => $currencies,
        ]);
    }

    public function faq(): View
    {
        return view('public.faq');
    }

    public function contact(): View
    {
        return view('public.contact', [
            'supportEmail' => $this->settings->supportEmail(),
            'supportPhone' => $this->settings->supportPhone(),
        ]);
    }

    public function trust(): View
    {
        return view('public.trust');
    }

    public function submitContact(ContactRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            Mail::raw(
                "New NARA contact message\n\nFrom: {$data['name']} <{$data['email']}>\nSubject: {$data['subject']}\n\n{$data['message']}",
                fn ($message) => $message->to($this->settings->supportEmail())->subject('[NARA Contact] '.$data['subject']),
            );
        } catch (\Throwable $exception) {
            Log::warning('Contact email could not be sent', ['message' => $exception->getMessage(), 'email' => $data['email']]);
        }

        return back()->with('contact_success', 'Thank you. Our team has received your message and will respond within one business day.');
    }

    public function terms(): View
    {
        return view('legal.terms');
    }

    public function privacy(): View
    {
        return view('legal.privacy');
    }

    public function refunds(): View
    {
        return view('legal.refund');
    }

    public function security(): View
    {
        return view('public.security');
    }

    public function track(Request $request): View
    {
        $reference = trim((string) $request->query('reference', ''));
        $reference = mb_substr($reference, 0, 120);
        $order = null;
        $emailResults = collect();
        $isEmail = filter_var($reference, FILTER_VALIDATE_EMAIL) !== false;
        $searched = $reference !== '';

        if ($searched) {
            if ($isEmail) {
                $emailResults = PaymentOrder::query()
                    ->with(['collections'])
                    ->where('creator_email_hash', hash('sha256', mb_strtolower($reference)))
                    ->latest()
                    ->limit(20)
                    ->get();
            } else {
                $order = PaymentOrder::query()
                    ->with(['virtualAccounts', 'collections', 'settlement.payouts', 'conversions', 'providerTransactions'])
                    ->where(function ($query) use ($reference): void {
                        $query->where('public_reference', $reference)
                            ->orWhere('provider_reference', $reference)
                            ->orWhereHas('virtualAccounts', fn ($virtual) => $virtual->where('provider_reference', $reference))
                            ->orWhereHas('collections', function ($collection) use ($reference): void {
                                $collection->where('transaction_reference', $reference)
                                    ->orWhere('provider_transaction_id', $reference)
                                    ->orWhere('provider_reference', $reference);
                            })
                            ->orWhereHas('providerTransactions', function ($transaction) use ($reference): void {
                                $transaction->where('provider_transaction_id', $reference)
                                    ->orWhere('provider_reference', $reference);
                            });
                    })
                    ->latest('id')
                    ->first();
            }
        }

        return view('public.track', [
            'reference' => $reference,
            'order' => $order,
            'emailResults' => $emailResults,
            'isEmail' => $isEmail,
            'searched' => $searched,
            'tracking' => $order ? OrderTracker::for($order) : null,
        ]);
    }

    public function developers(): View
    {
        return view('public.developers');
    }
}
