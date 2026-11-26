<?php

namespace Database\Seeders;

use App\Models\ApiClient;
use Illuminate\Database\Seeder;

class ApiClientSeeder extends Seeder
{
    public function run(): void
    {
        $rawKey = (string) env('NARA_DEV_API_KEY', '');

        if ($rawKey === '') {
            return;
        }

        ApiClient::updateOrCreate(
            ['key_hash' => hash('sha256', $rawKey)],
            [
                'name' => 'Local development key',
                'key_prefix' => substr($rawKey, 0, 16),
                'environment' => 'sandbox',
                'rate_limit_per_minute' => 300,
                'active' => true,
            ],
        );

        if (app()->runningInConsole()) {
            $this->command?->info('Local sandbox API client ensured from NARA_DEV_API_KEY.');
        }
    }
}
