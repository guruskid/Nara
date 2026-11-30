<?php

namespace App\Support;

use App\Enums\CollectionStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrder;

final class OrderTracker
{
    /**
     * @return array{
     *     state: string,
     *     headline: string,
     *     message: string,
     *     steps: array<int, array{key: string, label: string, state: string, detail: ?string}>
     * }
     */
    public static function for(PaymentOrder $order): array
    {
        $collections = $order->relationLoaded('collections')
            ? $order->collections
            : $order->collections()->get();

        $hasLate = $collections->contains(fn ($collection): bool => $collection->status === CollectionStatus::Late);
        $hasMismatch = $collections->contains(fn ($collection): bool => $collection->status === CollectionStatus::Mismatch);
        $hasReceived = $collections->contains(fn ($collection): bool => in_array($collection->status, [CollectionStatus::Received, CollectionStatus::Confirmed], true));

        $settlement = $order->settlement;
        $payout = $settlement?->payouts?->sortByDesc('id')->first();
        $paymentReceived = $order->hasReceivedPayment();

        $state = self::state($order, $hasLate, $hasMismatch, $hasReceived);

        $steps = [
            self::step('created', 'Request created', 'done', $order->created_at?->format('j M Y, g:ia')),
            self::step(
                'payment_window',
                $order->isOpenAmount() ? 'Open payment window' : 'Waiting for payment',
                $order->status === OrderStatus::Expired || $order->status === OrderStatus::Cancelled ? 'failed' : ($order->paid_at ? 'done' : 'active'),
                $order->payment_expires_at?->format('j M Y, g:ia').' expiry',
            ),
            self::step(
                'payment_received',
                $hasLate ? 'Late payment received' : ($hasMismatch ? 'Payment mismatch recorded' : 'Payment received'),
                $hasReceived ? 'done' : (($hasLate || $hasMismatch) ? 'active' : 'pending'),
                $order->paid_at?->format('j M Y, g:ia') ?? (($hasLate || $hasMismatch) ? 'Awaiting manual review' : null),
            ),
            self::step(
                'verification',
                'Payment verified',
                $order->paid_at && ! $order->requires_review ? 'done' : (($order->requires_review && $paymentReceived) ? 'active' : 'pending'),
                $order->requires_review && $paymentReceived ? ($order->metadata['review_reason'] ?? $order->risk_reason ?? 'Under review') : null,
            ),
        ];

        if ($order->collection_currency !== $order->settlement_currency) {
            $conversion = $order->conversions->sortByDesc('id')->first();
            $steps[] = self::step(
                'conversion',
                'Currency conversion',
                $conversion && in_array($conversion->status, ['completed', 'successful'], true)
                    ? 'done'
                    : (in_array($order->status, [OrderStatus::Processing], true) || $conversion ? 'active' : 'pending'),
                $conversion?->executed_rate ? 'Rate ₦'.number_format((float) $conversion->executed_rate, 2).' / '.$order->collection_currency->value.' 1' : null,
            );
        }

        $steps[] = self::step(
            'payout',
            'Payout to beneficiary',
            $order->status === OrderStatus::Settled ? 'done'
                : ($settlement?->status === SettlementStatus::Failed || $payout?->status === PayoutStatus::Failed ? 'failed'
                    : ($settlement ? 'active' : 'pending')),
            $payout?->status->label() ?? $settlement?->status->label(),
        );
        $steps[] = self::step('settled', 'Settled', $order->status === OrderStatus::Settled ? 'done' : 'pending', $order->settled_at?->format('j M Y, g:ia'));

        return [
            'state' => $state,
            'headline' => self::headline($state),
            'message' => self::message($state, $order, $hasLate),
            'steps' => $steps,
        ];
    }

    private static function state(PaymentOrder $order, bool $hasLate, bool $hasMismatch, bool $hasReceived): string
    {
        if ($order->status === OrderStatus::Settled) {
            return 'settled';
        }

        if ($order->status === OrderStatus::Cancelled) {
            return 'cancelled';
        }

        if ($order->requires_review && ($order->paid_at || $hasReceived)) {
            return $hasLate ? 'late_payment_review' : ($hasMismatch ? 'mismatch_review' : 'review');
        }

        if ($order->status === OrderStatus::RequiresReview) {
            return $hasLate ? 'late_payment_review' : ($hasMismatch ? 'mismatch_review' : 'review');
        }

        if ($order->status === OrderStatus::Expired) {
            return 'expired';
        }

        if ($order->status === OrderStatus::Failed) {
            return 'failed';
        }

        if ($order->status === OrderStatus::Processing) {
            return 'processing';
        }

        if ($order->paid_at || $hasReceived) {
            return 'payment_received';
        }

        return 'awaiting_payment';
    }

    private static function headline(string $state): string
    {
        return match ($state) {
            'awaiting_payment' => 'Waiting for your payer',
            'payment_received' => 'Payment received',
            'processing' => 'Settlement in progress',
            'settled' => 'Settled',
            'expired' => 'Payment request expired',
            'late_payment_review' => 'Late payment under review',
            'mismatch_review' => 'Payment amount under review',
            'review' => 'Payment under review',
            'cancelled' => 'Request cancelled',
            'failed' => 'Request failed',
            default => 'Status update',
        };
    }

    private static function message(string $state, PaymentOrder $order, bool $hasLate): string
    {
        return match ($state) {
            'awaiting_payment' => $order->isOpenAmount()
                ? 'The recipient has not fixed an amount. Send any agreed amount to the temporary account.'
                : 'Send exactly the requested amount to the temporary account before the expiry time.',
            'payment_received' => 'NARA verified the payment and is preparing the automatic settlement.',
            'processing' => 'NARA is converting or paying out the funds. This page updates automatically.',
            'settled' => 'The provider confirmed the payout to the verified beneficiary bank account.',
            'expired' => 'The payment window closed. If a payment was sent after expiry, NARA will record it for review rather than discard it.',
            'late_payment_review' => 'This payment arrived after the request expired. It has been recorded and is waiting for provider verification and manual reconciliation. No automatic payout has been started.',
            'mismatch_review' => 'The amount or currency did not exactly match the request. The payment is held while NARA verifies the provider transaction.',
            'review' => 'NARA has paused automatic settlement while the payment is reviewed.',
            'cancelled' => 'This request was cancelled before a payment was confirmed.',
            'failed' => 'This request could not be completed. Support has been notified.',
            default => 'NARA is checking the latest provider status.',
        };
    }

    /**
     * @return array{key: string, label: string, state: string, detail: ?string}
     */
    private static function step(string $key, string $label, string $state, ?string $detail): array
    {
        return compact('key', 'label', 'state', 'detail');
    }
}
