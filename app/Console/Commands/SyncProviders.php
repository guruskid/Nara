<?php

namespace App\Console\Commands;

use App\Services\Payments\ProviderRegistry;
use Illuminate\Console\Command;

class SyncProviders extends Command
{
    protected $signature = 'nara:sync-providers';

    protected $description = 'Synchronise configured payment providers and default capabilities into the database';

    public function handle(ProviderRegistry $registry): int
    {
        $providers = $registry->sync();

        foreach ($providers as $provider) {
            $this->line(sprintf('%s (%s) · %s', $provider->name, $provider->slug, $provider->enabled ? 'enabled' : 'disabled'));
        }

        return self::SUCCESS;
    }
}
