<?php

namespace App\Http\Controllers\Public;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Mail\PayerReceipt;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use App\Models\PaymentReport;
use App\Rules\NotDisposableEmail;
use App\Rules\Turnstile;
use App\Services\Admin\AdminAlertService;
use App\Support\OrderTracker;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentController extends Controller
{
    public function short(string $code): RedirectResponse
    {
        $order = PaymentOrder::query()->where('share_code', $code)->first();

        if ($order === null) {
            throw new NotFoundHttpException('Payment request not found.');
        }

        return redirect()->route('pay.show', ['token' => $order->publicToken()]);
    }

    public function show(Request $request, string $token): View
    {
        $order = $this->resolve($token);
        $order->load(['virtualAccount', 'beneficiary', 'refunds']);

        $threshold = (int) config('compliance.payer_protection.warning_threshold_minor', 10000000);
        $protected = ! $order->paid_at
            && $order->status === OrderStatus::AwaitingPayment
            && $order->collection_amount_minor !== null
            && (int) $order->collection_amount_minor >= $threshold
            && (bool) config('compliance.payer_protection.require_acknowledgement', true);
        $acknowledged = (bool) $request->session()->get('payer_protection_'.$order->id);
        $availableAt = $order->payment_details_available_at;
        $detailsAvailable = ! $protected || ($acknowledged && ($availableAt === null || $availableAt->isPast()));

        return view('payments.show', [
            'order' => $order,
            'publicToken' => $token,
            'sandbox' => $order->payment_provider === 'sandbox' && ! app()->environment('production'),
            'payerProtectionRequired' => $protected,
            'payerProtectionAcknowledged' => $acknowledged,
            'paymentDetailsAvailable' => $detailsAvailable,
            'paymentDetailsAvailableAt' => $availableAt,
        ]);
    }

    public function acknowledgeProtection(Request $request, string $token): RedirectResponse
    {
        $order = $this->resolve($token);

        $request->validate([
            'acknowledged' => ['accepted'],
        ]);

        $request->session()->put('payer_protection_'.$order->id, true);

        PaymentOrderEvent::query()->create([
            'payment_order_id' => $order->id,
            'event_type' => 'payer.protection_acknowledged',
            'description' => 'Payer acknowledged the scam warning before viewing payment details.',
            'actor_type' => 'payer',
            'metadata' => ['ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 500)],
            'occurred_at' => now(),
        ]);

        return redirect()->route('pay.show', ['token' => $token]);
    }

    public function report(Request $request, string $token, AdminAlertService $alerts): RedirectResponse
    {
        $order = $this->resolve($token);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'in:'.implode(',', array_keys(PaymentReport::REASONS))],
            'message' => ['required', 'string', 'min:5', 'max:1500'],
            'reporter_email' => ['nullable', 'email:rfc', 'max:190'],
        ]);

        PaymentReport::query()->create([
            'payment_order_id' => $order->id,
            'reason' => $validated['reason'],
            'message' => $validated['message'],
            'reporter_email' => $validated['reporter_email'] ?? null,
            'status' => 'open',
            'ip_address' => $request->ip(),
        ]);

        $alerts->send('Payer reported a payment problem', [
            'Order: '.$order->public_reference,
            'Reason: '.(PaymentReport::REASONS[$validated['reason']] ?? $validated['reason']),
            'Message: '.mb_substr($validated['message'], 0, 500),
            'Reporter: '.($validated['reporter_email'] ?? 'not provided'),
            'Status: '.$order->status->label(),
        ], ['super_admin', 'finance', 'support']);

        return back()->with('payer_report', 'Thank you. NARA support has received your report and will review the payment.');
    }

    public function emailReceipt(Request $request, string $token): RedirectResponse
    {
        $order = $this->resolve($token);

        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190', new NotDisposableEmail],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $email = mb_strtolower($validated['email']);
        $order->update([
            'payer_email_encrypted' => $email,
            'payer_email_hash' => hash('sha256', $email),
        ]);

        if ($order->paid_at !== null) {
            try {
                Mail::to($email)->send(new PayerReceipt($order->refresh()));
            } catch (\Throwable $exception) {
                return back()->withErrors(['email' => 'We could not send the receipt email. Please try again shortly.']);
            }

            return back()->with('payer_receipt', 'Receipt sent to '.$email.'.');
        }

        return back()->with('payer_receipt', 'Saved. We will email the receipt to '.$email.' when payment is confirmed.');
    }

    public function status(string $token): JsonResponse
    {
        $order = $this->resolve($token);
        $tracking = OrderTracker::for($order);

        return response()->json([
            'reference' => $order->public_reference,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'paid' => $order->paid_at !== null,
            'settled' => $order->status === OrderStatus::Settled,
            'requires_review' => $order->requires_review,
            'tracking_state' => $tracking['state'],
            'tracking_headline' => $tracking['headline'],
            'tracking_message' => $tracking['message'],
            'expires_at' => $order->payment_expires_at->toIso8601String(),
            'expired' => $order->isExpired(),
            'server_time' => now()->toIso8601String(),
        ])->header('Cache-Control', 'no-store, max-age=0');
    }

    public function receipt(string $token): View
    {
        $order = $this->resolve($token);

        if ($order->paid_at === null) {
            throw new NotFoundHttpException('Receipt not available until payment is confirmed.');
        }

        $order->load(['beneficiary', 'collections', 'settlement', 'virtualAccount']);

        return view('orders.receipt', [
            'order' => $order,
            'isPublic' => true,
        ]);
    }

    public function qr(string $token): Response
    {
        return $this->qrResponse($this->resolve($token));
    }

    public function qrShort(string $code): Response
    {
        $order = PaymentOrder::query()->where('share_code', $code)->first();

        if ($order === null) {
            throw new NotFoundHttpException('Payment request not found.');
        }

        return $this->qrResponse($order);
    }

    private function qrResponse(PaymentOrder $order): Response
    {
        $result = (new Builder(
            writer: new PngWriter,
            data: $order->shortPayUrl(),
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 520,
            margin: 16,
            foregroundColor: new Color(6, 78, 59),
            backgroundColor: new Color(255, 255, 255),
        ))->build();

        return response($result->getString(), 200, [
            'Content-Type' => $result->getMimeType(),
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function resolve(string $token): PaymentOrder
    {
        $order = PaymentOrder::findByPublicToken($token);

        if ($order === null) {
            throw new NotFoundHttpException('Payment request not found.');
        }

        return $order;
    }
}
