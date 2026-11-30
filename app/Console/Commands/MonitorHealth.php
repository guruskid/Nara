<?php

namespace App\Console\Commands;

use App\Services\Admin\AdminAlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MonitorHealth extends Command
{
    protected $signature = 'nara:monitor-health {--max-heartbeat-minutes=10}';

    protected $description = 'Check database, cache, storage and queue worker heartbeat, then alert admins on failure';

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

        $heartbeat = Cache::get('nara.queue.heartbeat');
        $maxMinutes = max(1, (int) $this->option('max-heartbeat-minutes'));

        $checks['queue_worker'] = $heartbeat !== null
            && Carbon::parse((string) $heartbeat)->gt(now()->subMinutes($maxMinutes));

        $failures = array_keys(array_filter($checks, fn (bool $ok): bool => ! $ok));
        $signature = implode(',', $failures);

        if ($failures === []) {
            Cache::forget('nara.health.alert_signature');
            $this->info('All health checks passed.');

            return self::SUCCESS;
        }

        if (Cache::get('nara.health.alert_signature') !== $signature) {
            $alerts->send('NARA health check failed', [
                'Failing checks: '.implode(', ', $failures),
                'Queue heartbeat: '.($heartbeat ?? 'missing'),
                'Checked at: '.now()->toIso8601String(),
            ]);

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
}
