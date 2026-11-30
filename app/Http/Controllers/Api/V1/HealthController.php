<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function (): void {
                Cache::put('nara.health.probe', true, 30);

                if (Cache::get('nara.health.probe') !== true) {
                    throw new \RuntimeException('Cache probe failed.');
                }
            }),
            'storage' => is_writable(storage_path()),
        ];

        $failedJobs = 0;

        try {
            $failedJobs = DB::table('failed_jobs')->count();
        } catch (\Throwable) {
            // The database check already reports the failure.
        }

        $heartbeat = Cache::get('nara.queue.heartbeat');
        $workerHealthy = $heartbeat !== null
            && Carbon::parse((string) $heartbeat)->gt(now()->subMinutes(10));

        $healthy = $checks['database'] && $checks['cache'] && $checks['storage'];

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => 'nara',
            'api_version' => 'v1',
            'time' => now()->toIso8601String(),
            'checks' => $checks,
            'queue' => [
                'failed_jobs' => $failedJobs,
                'worker_heartbeat' => $heartbeat,
                'worker_healthy' => $workerHealthy,
            ],
        ], $healthy ? 200 : 503);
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
