<?php

namespace App\Services\Compliance\Identity;

use App\Services\Compliance\Identity\Contracts\IdentityProviderInterface;
use App\Services\Compliance\Identity\Providers\HttpIdentityProvider;
use App\Services\Compliance\Identity\Providers\ReviewIdentityProvider;

final class IdentityProviderManager
{
    public function driver(): IdentityProviderInterface
    {
        if (config('compliance.identity_provider.driver') === 'http') {
            return new HttpIdentityProvider(
                endpoint: (string) config('compliance.identity_provider.endpoint', ''),
                apiKey: (string) config('compliance.identity_provider.api_key', ''),
                timeout: (int) config('compliance.identity_provider.timeout', 20),
            );
        }

        return new ReviewIdentityProvider;
    }
}
