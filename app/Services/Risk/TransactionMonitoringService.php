<?php

namespace App\Services\Risk;

use App\Models\PaymentOrder;

final class TransactionMonitoringService
{
    /**
     * @return array{status: string, reasons: array<int, string>, signals: array<string, int>}
     */
    public function assessOrder(PaymentOrder $order): array
    {
        if (! (bool) config('fraud.monitoring.enabled', true)) {
            return ['status' => 'clear', 'reasons' => [], 'signals' => []];
        }

        $since = now()->subDay();
        $reviewThreshold = (int) config('fraud.thresholds.review_amount_minor', 200000000);
        $base = PaymentOrder::query()
            ->where('creator_email_hash', $order->creator_email_hash)
            ->where('created_at', '>=', $since)
            ->whereKeyNot($order->id);

        $structuring = (clone $base)
            ->where('collection_amount_minor', '>=', (int) ($reviewThreshold * 0.8))
            ->where('collection_amount_minor', '<', $reviewThreshold)
            ->count();

        $roundAmounts = (clone $base)
            ->whereNotNull('collection_amount_minor')
            ->whereRaw('MOD(collection_amount_minor, 1000000) = 0')
            ->count();

        $beneficiaries = (clone $base)->distinct()->count('beneficiary_id');

        $reasons = [];
        $status = 'clear';

        if ($structuring >= (int) config('fraud.monitoring.structuring_count', 5)) {
            $status = 'review';
            $reasons[] = 'Multiple orders sit just below the review threshold (possible structuring).';
        }

        if ($roundAmounts >= (int) config('fraud.monitoring.round_amount_count', 5)) {
            $status = 'review';
            $reasons[] = 'Multiple round-value orders were created in 24 hours.';
        }

        if ($beneficiaries >= (int) config('fraud.monitoring.same_email_beneficiaries', 5)) {
            $status = 'review';
            $reasons[] = 'One creator email is linked to multiple beneficiaries in 24 hours.';
        }

        return [
            'status' => $status,
            'reasons' => $reasons,
            'signals' => [
                'structuring_orders' => $structuring,
                'round_amount_orders' => $roundAmounts,
                'distinct_beneficiaries' => $beneficiaries,
            ],
        ];
    }
}
