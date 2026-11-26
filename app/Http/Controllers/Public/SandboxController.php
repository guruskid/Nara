<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use App\Services\Webhooks\PaymentWebhookService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SandboxController extends Controller
{
    public function __construct(private readonly PaymentWebhookService $webhooks) {}

    public function show(string $token): View
    {
        $this->guard();

        $order = PaymentOrder::findByPublicToken($token);

        abort_if($order === null, 404);

        return view('payments.sandbox', ['order' => $order, 'publicToken' => $token]);
    }

    public function pay(Request $request, string $token): RedirectResponse
    {
        $this->guard();

        $order = PaymentOrder::findByPublicToken($token);

        abort_if($order === null, 404);

        $request->validate([
            'amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
        ]);

        $amountMinor = $request->filled('amount')
            ? Money::fromDecimal((string) $request->input('amount'), $order->collection_currency)->minor
            : (int) ($order->collection_amount_minor ?? 0);

        if ($amountMinor <= 0) {
            return back()->withErrors(['amount' => 'Enter a positive sandbox amount.']);
        }

        $payload = [
            'event_id' => 'sbx_'.bin2hex(random_bytes(8)),
            'type' => 'collection.successful',
            'order_reference' => $order->public_reference,
            'transaction_id' => 'sbxtxn_'.bin2hex(random_bytes(8)),
            'amount_minor' => $amountMinor,
            'currency' => $order->collection_currency->value,
            'provider_reference' => $order->provider_reference,
            'paid_at' => now()->toIso8601String(),
        ];

        $event = $this->webhooks->ingestSandbox($payload);

        return redirect()
            ->route('sandbox.show', ['token' => $token])
            ->with('sandbox_result', 'Sandbox payment event '.$event->id.' accepted. It will be processed by the queue.');
    }

    private function guard(): void
    {
        abort_if(app()->environment('production'), 404);
        abort_unless((bool) config('nara.sandbox.enabled'), 404);
    }
}
