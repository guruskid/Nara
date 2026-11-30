<?php

namespace App\Services\Risk;

use App\Enums\Currency;
use App\Enums\PayoutStatus;
use App\Models\Collection;
use App\Models\PaymentOrder;
use App\Models\Payout;
use App\Support\Money;

final class TransactionLimitService
{
    /**
     * @return array{status: string, reasons: array<int, string>, signals: array<string, int|float>}
     */
    public function assess(PaymentOrder $order): array
    {
        if (! (bool) config('transaction_limits.enabled', true) || $order->collection_currency !== Currency::NGN) {
            return ['status' => 'clear', 'reasons' => [], 'signals' => []];
        }

        $proposed = $order->paid_at === null ? (int) ($order->collection_amount_minor ?? 0) : 0;
        $sinceDay = now()->subDay();
        $sinceMonth = now()->subDays(30);

        $creatorDaily = $this->sumFor($order, $sinceDay, 'creator') + $proposed;
        $creatorMonthly = $this->sumFor($order, $sinceMonth, 'creator') + $proposed;
        $beneficiaryDaily = $this->sumFor($order, $sinceDay, 'beneficiary') + $proposed;
        $beneficiaryMonthly = $this->sumFor($order, $sinceMonth, 'beneficiary') + $proposed;
        $deviceDaily = $this->sumFor($order, $sinceDay, 'device') + $proposed;
        $ipDaily = $this->sumFor($order, $sinceDay, 'ip') + $proposed;

        $multiplier = $this->trustedMultiplier($order);
        $reviewRatio = max(0.1, min(1.0, (float) config('transaction_limits.review_ratio', 0.8)));

        $checks = [
            ['Creator daily limit', $creatorDaily, $this->limit('creator.daily_minor')],
            ['Creator 30-day limit', $creatorMonthly, $this->limit('creator.monthly_minor')],
            ['Beneficiary daily limit', $beneficiaryDaily, $this->limit('beneficiary.daily_minor') * $multiplier],
            ['Beneficiary 30-day limit', $beneficiaryMonthly, $this->limit('beneficiary.monthly_minor') * $multiplier],
            ['Device daily limit', $deviceDaily, $this->limit('device.daily_minor')],
            ['IP daily limit', $ipDaily, $this->limit('ip.daily_minor')],
        ];

        $status = 'clear';
        $reasons = [];

        foreach ($checks as [$label, $amount, $limit]) {
            if ($limit <= 0) {
                continue;
            }

            if ($amount > $limit) {
                $status = 'hold';
                $reasons[] = $label.' exceeded ('.$this->format($amount, $order).' / '.$this->format((int) $limit, $order).').';
            } elseif ($amount >= $limit * $reviewRatio) {
                if ($status === 'clear') {
                    $status = 'review';
                }

                $reasons[] = $label.' is close to the limit ('.$this->format($amount, $order).' / '.$this->format((int) $limit, $order).').';
            }
        }

        return [
            'status' => $status,
            'reasons' => array_values(array_unique($reasons)),
            'signals' => [
                'creator_daily_minor' => $creatorDaily,
                'creator_monthly_minor' => $creatorMonthly,
                'beneficiary_daily_minor' => $beneficiaryDaily,
                'beneficiary_monthly_minor' => $beneficiaryMonthly,
                'device_daily_minor' => $deviceDaily,
                'ip_daily_minor' => $ipDaily,
                'trusted_multiplier' => $multiplier,
            ],
        ];
    }

    private function sumFor(PaymentOrder $order, \DateTimeInterface $since, string $scope): int
    {
        $query = Collection::query()
            ->where('created_at', '>=', $since)
            ->whereHas('order', function ($query) use ($order, $scope): void {
                match ($scope) {
                    'creator' => $query->where('creator_email_hash', $order->creator_email_hash),
                    'beneficiary' => $query->where('beneficiary_id', $order->beneficiary_id),
                    'device' => $query->where('device_hash', $order->device_hash),
                    'ip' => $query->where('metadata->ip', (string) (($order->metadata['ip'] ?? '') ?: '')),
                    default => $query->whereKey($order->id),
                };
            });

        if ($scope === 'ip' && blank($order->metadata['ip'] ?? null)) {
            return 0;
        }

        return (int) $query->sum('amount_minor');
    }

    private function trustedMultiplier(PaymentOrder $order): float
    {
        $minimum = max(1, (int) config('transaction_limits.trusted.min_successful_payouts', 5));

        if ($order->beneficiary === null || ! $order->beneficiary->isKycVerified()) {
            return 1.0;
        }

        $successfulPayouts = Payout::query()
            ->where('status', PayoutStatus::Successful->value)
            ->whereHas('settlement', fn ($query) => $query->where('beneficiary_id', $order->beneficiary_id))
            ->count();

        return $successfulPayouts >= $minimum
            ? max(1.0, (float) config('transaction_limits.trusted.multiplier', 2.0))
            : 1.0;
    }

    private function limit(string $key): int
    {
        return (int) config('transaction_limits.'.$key, 0);
    }

    private function format(int $minor, PaymentOrder $order): string
    {
        return Money::fromMinor($minor, $order->collection_currency)->format();
    }
}
