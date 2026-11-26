<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Api\ApiKeyService;
use Illuminate\Console\Command;

class CreateApiClient extends Command
{
    protected $signature = 'nara:create-api-client {name} {--sandbox : Sandbox environment} {--live : Live environment} {--rate=60 : Rate limit per minute} {--user= : Developer email to assign the key to}';

    protected $description = 'Create a developer API client and print its one-time API key';

    public function handle(ApiKeyService $keys): int
    {
        $environment = $this->option('live') ? 'live' : 'sandbox';

        $userId = null;

        if ($email = $this->option('user')) {
            $user = User::query()->where('email', mb_strtolower((string) $email))->first();

            if ($user === null) {
                $this->error('No developer account found for '.$email.'.');

                return self::FAILURE;
            }

            $userId = $user->id;
        }

        $issued = $keys->issue((string) $this->argument('name'), $environment, (int) $this->option('rate'), $userId);

        $this->info('API client created.');
        $this->line('Environment: '.$issued['client']->environment);
        $this->line('Key prefix:  '.$issued['client']->key_prefix);
        $this->newLine();
        $this->warn('ONE-TIME API KEY — store it securely:');
        $this->line($issued['key']);

        return self::SUCCESS;
    }
}
