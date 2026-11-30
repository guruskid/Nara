<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class QueueHeartbeat extends Command
{
    protected $signature = 'nara:queue-heartbeat';

    protected $description = 'Record a queue worker heartbeat for health monitoring';

    public function handle(): int
    {
        Cache::put('nara.queue.heartbeat', now()->toIso8601String(), now()->addMinutes(15));

        return self::SUCCESS;
    }
}
