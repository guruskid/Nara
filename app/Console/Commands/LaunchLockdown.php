<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use Illuminate\Console\Command;

class LaunchLockdown extends Command
{
    protected $signature = 'nara:launch {state? : on, off or status}';

    protected $description = 'Enable or disable the coming-soon launch lockdown';

    public function handle(): int
    {
        $state = strtolower((string) ($this->argument('state') ?: 'status'));

        if (! in_array($state, ['on', 'off', 'status'], true)) {
            $this->error('Use: php artisan nara:launch on|off|status');

            return self::FAILURE;
        }

        if ($state === 'status') {
            $enabled = SystemSetting::bool('coming_soon_enabled', false);
            $this->info('Launch lockdown is '.($enabled ? 'ON' : 'OFF').'.');

            return self::SUCCESS;
        }

        SystemSetting::updateOrCreate(
            ['key' => 'coming_soon_enabled'],
            [
                'value' => $state === 'on',
                'type' => 'boolean',
                'group' => 'general',
                'label' => 'Launch lockdown (coming soon for everyone)',
                'description' => 'Renders the coming-soon page in place on all public pages, payment links and the developer portal, and returns 503 for APIs. Admin, webhooks and health checks remain available.',
            ],
        );

        if ($state === 'on') {
            $this->warn('Launch lockdown enabled. Public pages and payment links now show the coming-soon page in place; APIs return 503.');
            $this->line('Admin, provider webhooks and health checks remain available.');
        } else {
            $this->info('Launch lockdown disabled. The public site is live again.');
        }

        return self::SUCCESS;
    }
}
