<?php

namespace App\Console\Commands;

use App\Models\AdminActivityLog;
use App\Services\Admin\AdminAlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class AlertSuspiciousAdminActivity extends Command
{
    protected $signature = 'nara:alert-suspicious-admin-activity';

    protected $description = 'Detect bursts of failed logins and sensitive administrator activity';

    public function handle(AdminAlertService $alerts): int
    {
        $signals = [];
        $failedLogins = AdminActivityLog::query()
            ->where('action', 'admin.login_failed')
            ->where('created_at', '>=', now()->subHour())
            ->selectRaw('ip_address, count(*) as attempts')
            ->groupBy('ip_address')
            ->having('attempts', '>=', 5)
            ->get();

        foreach ($failedLogins as $login) {
            $signals[] = 'IP '.($login->ip_address ?: 'unknown').' had '.$login->attempts.' failed admin logins in the last hour.';
        }

        $sensitiveActions = [
            'settlement.hold_released', 'payout.retry', 'risk.alert_resolved',
            'provider.routing_changed', 'settings.change_approved', 'admin_user.mfa_reset',
        ];
        $bursts = AdminActivityLog::query()
            ->whereIn('action', $sensitiveActions)
            ->where('created_at', '>=', now()->subMinutes(15))
            ->selectRaw('admin_user_id, count(*) as actions')
            ->groupBy('admin_user_id')
            ->having('actions', '>=', 10)
            ->get();

        foreach ($bursts as $burst) {
            $signals[] = 'Administrator #'.$burst->admin_user_id.' performed '.$burst->actions.' sensitive actions in 15 minutes.';
        }

        if ($signals === []) {
            $this->info('No suspicious administrator activity detected.');

            return self::SUCCESS;
        }

        $signature = hash('sha256', implode('|', $signals));

        if (Cache::add('nara.admin.activity.alert.'.$signature, true, now()->addHours(6))) {
            $alerts->send('Suspicious administrator activity detected', $signals, ['super_admin']);
        }

        $this->warn('Detected '.count($signals).' suspicious activity signal(s).');

        return self::SUCCESS;
    }
}
