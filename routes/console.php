<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('nara:expire-orders')->everyMinute()->withoutOverlapping();
Schedule::command('nara:expiry-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('nara:expiry-notices')->everyTenMinutes()->withoutOverlapping();
Schedule::command('nara:archive-expired-orders')->hourly()->withoutOverlapping();
Schedule::command('nara:check-payouts')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('nara:daily-reconciliation')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('nara:prune-api-logs --days=30')->daily()->withoutOverlapping();
Schedule::command('nara:alert-failed-jobs')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('nara:queue-heartbeat')->everyMinute()->withoutOverlapping();

// Safety net for single-process setups: if only schedule:work is running,
// drain queued mail/webhook/settlement jobs instead of leaving them pending.
Schedule::command('queue:work --queue=default,webhooks,settlements,payouts,notifications --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('nara:monitor-health')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('nara:verify-settings')->hourly()->withoutOverlapping();
Schedule::command('nara:verify-audit-chain')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('nara:verify-ledger')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('nara:audit-virtual-accounts')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('nara:alert-stale-recoveries')->hourly()->withoutOverlapping();
Schedule::command('nara:alert-suspicious-admin-activity')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('nara:export-aml --days=30')->weeklyOn(1, '02:00')->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();
