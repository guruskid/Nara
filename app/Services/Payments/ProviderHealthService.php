<?php

namespace App\Services\Payments;

use App\Services\Admin\AdminAlertService;
use App\Services\Payments\Exceptions\PaymentProviderException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Per-provider failure tracking and circuit breaking for outbound provider calls.
 *
 * Webhook verification never consults this service: inbound provider events must
 * keep being accepted even while outbound calls are paused.
 */
final class ProviderHealthService
{
    private const FAILURE_KEY = 'nara.provider.health.failures.';

    private const OPEN_KEY = 'nara.provider.health.open_until.';

    private const ERROR_KEY = 'nara.provider.health.last_error.';

    private const ALERT_KEY = 'nara.provider.health.alerted.';

    private const LATENCY_KEY = 'nara.provider.health.latency.';

    public function failureThreshold(): int
    {
        return max(1, (int) config('payments.health.failure_threshold', 5));
    }

    public function cooldownSeconds(): int
    {
        return max(10, (int) config('payments.health.cooldown_seconds', 120));
    }

    public function failureWindowMinutes(): int
    {
        return max(1, (int) config('payments.health.failure_window_minutes', 10));
    }

    public function isOpen(string $slug): bool
    {
        $until = Cache::get(self::OPEN_KEY.$slug);

        if ($until === null) {
            return false;
        }

        if (now()->timestamp < (int) $until) {
            return true;
        }

        Cache::forget(self::OPEN_KEY.$slug);
        Cache::forget(self::FAILURE_KEY.$slug);

        return false;
    }

    public function openUntil(string $slug): ?Carbon
    {
        if (! $this->isOpen($slug)) {
            return null;
        }

        return Carbon::createFromTimestamp((int) Cache::get(self::OPEN_KEY.$slug));
    }

    public function lastError(string $slug): ?string
    {
        $value = Cache::get(self::ERROR_KEY.$slug);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function failureCount(string $slug): int
    {
        return (int) Cache::get(self::FAILURE_KEY.$slug, 0);
    }

    public function assertAvailable(string $slug): void
    {
        if ($this->isOpen($slug)) {
            throw new PaymentProviderException(sprintf(
                '%s is temporarily paused after repeated provider failures. Retry after %s.',
                $slug,
                $this->openUntil($slug)?->toIso8601String() ?? 'the cooldown window',
            ), ['provider' => $slug, 'circuit_open' => true]);
        }
    }

    public function recordSuccess(string $slug, ?int $latencyMs = null): void
    {
        Cache::forget(self::FAILURE_KEY.$slug);
        Cache::forget(self::OPEN_KEY.$slug);
        Cache::forget(self::ERROR_KEY.$slug);
        Cache::forget(self::ALERT_KEY.$slug);

        if ($latencyMs !== null) {
            Cache::put(self::LATENCY_KEY.$slug, max(0, $latencyMs), now()->addHours(24));
        }
    }

    public function recordFailure(string $slug, string $reason): void
    {
        $failures = $this->failureCount($slug) + 1;

        Cache::put(self::FAILURE_KEY.$slug, $failures, now()->addMinutes($this->failureWindowMinutes()));
        Cache::put(self::ERROR_KEY.$slug, mb_substr($reason, 0, 500), now()->addHours(24));

        if ($failures < $this->failureThreshold()) {
            return;
        }

        $cooldown = $this->cooldownSeconds();
        Cache::put(self::OPEN_KEY.$slug, now()->addSeconds($cooldown)->timestamp, now()->addSeconds($cooldown));
        Cache::forget(self::FAILURE_KEY.$slug);

        if (Cache::get(self::ALERT_KEY.$slug) === null) {
            Cache::put(self::ALERT_KEY.$slug, true, now()->addHours(1));

            app(AdminAlertService::class)->send('Payment provider circuit opened', [
                'Provider: '.$slug,
                'Reason: '.mb_substr($reason, 0, 300),
                'Cooldown until: '.now()->addSeconds($cooldown)->toIso8601String(),
                'Inbound webhooks continue to be processed during the cooldown.',
            ]);
        }
    }

    /**
     * @param  array<int, string>  $slugs
     * @return array<string, array{slug: string, failed: bool, open: bool, open_until: string|null, failures: int, last_error: string|null}>
     */
    public function statuses(array $slugs): array
    {
        $statuses = [];

        foreach ($slugs as $slug) {
            $statuses[$slug] = [
                'slug' => $slug,
                'failed' => $this->lastError($slug) !== null || $this->isOpen($slug),
                'open' => $this->isOpen($slug),
                'open_until' => $this->openUntil($slug)?->toDateTimeString(),
                'failures' => $this->failureCount($slug),
                'last_error' => $this->lastError($slug),
                'latency_ms' => (int) Cache::get(self::LATENCY_KEY.$slug, 0),
            ];
        }

        return $statuses;
    }
}
