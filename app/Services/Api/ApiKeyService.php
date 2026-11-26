<?php

namespace App\Services\Api;

use App\Models\ApiClient;
use Illuminate\Support\Str;

final class ApiKeyService
{
    /**
     * @return array{client: ApiClient, key: string}
     */
    public function issue(string $name, string $environment = 'sandbox', int $rateLimitPerMinute = 60, ?int $userId = null): array
    {
        $environment = in_array($environment, ['sandbox', 'live'], true) ? $environment : 'sandbox';
        $rawKey = 'nara_'.$environment.'_'.Str::random(40);

        $client = ApiClient::create([
            'name' => $name,
            'user_id' => $userId,
            'key_prefix' => substr($rawKey, 0, 16),
            'key_hash' => hash('sha256', $rawKey),
            'environment' => $environment,
            'rate_limit_per_minute' => max(1, $rateLimitPerMinute),
            'active' => true,
        ]);

        return ['client' => $client, 'key' => $rawKey];
    }
}
