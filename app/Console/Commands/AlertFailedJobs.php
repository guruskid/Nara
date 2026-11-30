<?php

namespace App\Console\Commands;

use App\Services\Admin\AdminAlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AlertFailedJobs extends Command
{
    protected $signature = 'nara:alert-failed-jobs {--limit=20 : Maximum jobs included in one alert}';

    protected $description = 'Alert administrators about new failed queue jobs';

    public function handle(AdminAlertService $alerts): int
    {
        $lastId = (int) Cache::get('nara.failed_jobs.last_alert_id', 0);
        $limit = max(1, (int) $this->option('limit'));

        $jobs = DB::table('failed_jobs')
            ->where('id', '>', $lastId)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($jobs->isEmpty()) {
            $this->info('No new failed jobs.');

            return self::SUCCESS;
        }

        $alerts->send('Failed queue jobs need attention', [
            'New failed jobs: '.$jobs->count(),
            'Latest queue: '.$jobs->last()->queue,
            'Latest error: '.mb_substr((string) $jobs->last()->exception, 0, 500),
            'Open Admin → Queue monitor to retry or delete them.',
        ]);

        Cache::forever('nara.failed_jobs.last_alert_id', (int) $jobs->last()->id);

        $this->info('Alert sent for '.$jobs->count().' new failed job(s).');

        return self::SUCCESS;
    }
}
