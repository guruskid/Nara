<?php

namespace App\Console\Commands;

use App\Models\ApiRequestLog;
use App\Models\ApiWebhookDelivery;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneApiLogs extends Command
{
    protected $signature = 'nara:prune-api-logs {--days=30 : Keep API request logs for this many days} {--dry-run : Report what would be removed}';

    protected $description = 'Prune old API request logs, expired idempotency keys and delivered webhook history';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);
        $dryRun = (bool) $this->option('dry-run');

        $requestLogs = ApiRequestLog::query()->where('created_at', '<', $cutoff)->count();
        $idempotencyKeys = DB::table('api_idempotency_keys')->where('created_at', '<', now()->subDays(2))->count();
        $webhookDeliveries = ApiWebhookDelivery::query()->where('created_at', '<', now()->subDays(90))->count();

        if ($dryRun) {
            $this->info("Would delete {$requestLogs} API request log(s), {$idempotencyKeys} idempotency key(s) and {$webhookDeliveries} webhook delivery record(s).");

            return self::SUCCESS;
        }

        $deletedLogs = ApiRequestLog::query()->where('created_at', '<', $cutoff)->delete();
        $deletedKeys = DB::table('api_idempotency_keys')->where('created_at', '<', now()->subDays(2))->delete();
        $deletedDeliveries = ApiWebhookDelivery::query()->where('created_at', '<', now()->subDays(90))->delete();

        $this->info("Deleted {$deletedLogs} API request log(s), {$deletedKeys} idempotency key(s) and {$deletedDeliveries} webhook delivery record(s).");

        return self::SUCCESS;
    }
}
