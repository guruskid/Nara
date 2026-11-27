<?php

namespace App\Http\Controllers\Public;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Mail\PayerReceipt;
use App\Models\PaymentOrder;
use App\Rules\Turnstile;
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
    public function show(string $token): View
    {
        $order = $this->resolve($token);
        $order->load(['virtualAccount', 'beneficiary']);

        return view('payments.show', [
            'order' => $order,
            'publicToken' => $token,
            'sandbox' => $order->payment_provider === 'sandbox' && ! app()->environment('production'),
        ]);
    }

    public function emailReceipt(Request $request, string $token): RedirectResponse
    {
        $order = $this->resolve($token);

        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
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
        $order = $this->resolve($token);

        $result = (new Builder(
            writer: new PngWriter,
            data: $order->payUrl(),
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
