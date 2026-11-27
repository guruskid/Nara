<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('nara:expire-orders')->everyMinute()->withoutOverlapping();
Schedule::command('nara:expiry-reminders')->everyMinute()->withoutOverlapping();
Schedule::command('nara:check-payouts')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('nara:daily-reconciliation')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();
