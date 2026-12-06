<?php

namespace App\Console\Commands;

use App\Jobs\RecordQueueHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class QueueHeartbeat extends Command
{
    protected $signature = 'nara:queue-heartbeat';

    protected $description = 'Record a scheduler heartbeat and probe the queue worker';

    public function handle(): int
    {
        // The scheduler writes this directly, so a stale value means
        // schedule:work / cron is not running.
        Cache::put('nara.scheduler.heartbeat', now()->toIso8601String(), now()->addMinutes(15));

        // The worker writes the queue heartbeat when it processes this job,
        // so a stale value means the queue worker is not running.
        RecordQueueHeartbeat::dispatch();

        return self::SUCCESS;
    }
}
