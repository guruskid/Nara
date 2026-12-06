<?php

namespace App\Console\Commands;

use App\Services\Admin\AdminAlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MonitorHealth extends Command
{
    protected $signature = 'nara:monitor-health
        {--max-heartbeat-minutes=10 : Treat heartbeats older than this as stale}
        {--max-job-age-minutes=15 : Treat pending queue jobs older than this as a backlog}';

    protected $description = 'Check database, cache, storage, scheduler, queue worker and backlog, then alert admins on failure';

    public function handle(AdminAlertService $alerts): int
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function (): void {
                Cache::put('nara.health.monitor', true, 30);

                if (Cache::get('nara.health.monitor') !== true) {
                    throw new \RuntimeException('Cache probe failed.');
                }
            }),
            'storage' => is_writable(storage_path()),
        ];

        $maxMinutes = max(1, (int) $this->option('max-heartbeat-minutes'));
        $maxJobAge = max(1, (int) $this->option('max-job-age-minutes'));

        $schedulerHeartbeat = Cache::get('nara.scheduler.heartbeat');
        $queueHeartbeat = Cache::get('nara.queue.heartbeat');

        $checks['scheduler'] = $this->isFresh($schedulerHeartbeat, $maxMinutes);
        $checks['queue_worker'] = $this->isFresh($queueHeartbeat, $maxMinutes);

        $pendingJobs = $this->pendingJobCount($maxJobAge);
        $checks['queue_backlog'] = $pendingJobs === 0;

        $failures = array_keys(array_filter($checks, fn (bool $ok): bool => ! $ok));
        $signature = implode(',', $failures);

        if ($failures === []) {
            Cache::forget('nara.health.alert_signature');
            $this->info('All health checks passed.');

            return self::SUCCESS;
        }

        if (Cache::get('nara.health.alert_signature') !== $signature) {
            try {
                // Send synchronously: the queue worker may be the failing
                // component, so a queued alert could never be delivered.
                $alerts->send('NARA health check failed', [
                    'Failing checks: '.implode(', ', $failures),
                    'Scheduler heartbeat: '.($schedulerHeartbeat ?? 'missing'),
                    'Queue heartbeat: '.($queueHeartbeat ?? 'missing'),
                    'Pending jobs older than '.$maxJobAge.' min: '.$pendingJobs,
                    'Checked at: '.now()->toIso8601String(),
                ], queue: false);
            } catch (\Throwable $exception) {
                Log::warning('NARA health alert could not be sent', [
                    'message' => $exception->getMessage(),
                ]);
            }

            Cache::put('nara.health.alert_signature', $signature, now()->addHours(6));
        }

        $this->warn('Health checks failed: '.implode(', ', $failures));

        return self::FAILURE;
    }

    private function check(callable $probe): bool
    {
        try {
            $probe();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function isFresh(mixed $heartbeat, int $minutes): bool
    {
        return $heartbeat !== null
            && Carbon::parse((string) $heartbeat)->gt(now()->subMinutes($minutes));
    }

    private function pendingJobCount(int $maxAgeMinutes): int
    {
        try {
            return DB::table('jobs')
                ->where('available_at', '<=', now()->getTimestamp())
                ->where('created_at', '<=', now()->subMinutes($maxAgeMinutes)->getTimestamp())
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
