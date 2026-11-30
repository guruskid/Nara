<?php

namespace App\Services\Api;

use App\Models\ApiClient;
use App\Models\User;
use Illuminate\Support\Str;

final class ApiKeyService
{
    /**
     * @param  array<int, string>|null  $scopes
     * @param  array<int, string>|null  $allowedIps
     * @return array{client: ApiClient, key: string}
     */
    public function issue(
        string $name,
        string $environment = 'sandbox',
        int $rateLimitPerMinute = 60,
        ?int $userId = null,
        ?array $scopes = null,
        ?array $allowedIps = null,
        ?string $expiresAt = null,
        ?int $organisationId = null,
    ): array {
        $environment = in_array($environment, ['sandbox', 'live'], true) ? $environment : 'sandbox';

        if ($organisationId === null && $userId !== null) {
            $organisationId = User::query()->find($userId)?->personalOrganisation()->id;
        }
        $rawKey = 'nara_'.$environment.'_'.Str::random(40);

        $client = ApiClient::create([
            'name' => $name,
            'user_id' => $userId,
            'organisation_id' => $organisationId,
            'key_prefix' => substr($rawKey, 0, 16),
            'key_hash' => hash('sha256', $rawKey),
            'environment' => $environment,
            'rate_limit_per_minute' => max(1, $rateLimitPerMinute),
            'scopes' => $scopes ?? ApiClient::DEFAULT_SCOPES,
            'allowed_ips' => $allowedIps,
            'expires_at' => $expiresAt,
            'active' => true,
        ]);

        return ['client' => $client, 'key' => $rawKey];
    }
}
