<?php

namespace App\Services\Compliance;

use App\Services\Compliance\Contracts\KycProviderInterface;
use App\Services\Compliance\Providers\HttpKycProvider;
use App\Services\Compliance\Providers\ManualKycProvider;
use App\Services\Compliance\Providers\ReviewKycProvider;

final class KycProviderManager
{
    public function driver(): KycProviderInterface
    {
        $driver = (string) config('compliance.kyc_provider.driver', 'review');

        if ($driver === 'http') {
            return new HttpKycProvider(
                endpoint: (string) config('compliance.kyc_provider.endpoint', ''),
                apiKey: (string) config('compliance.kyc_provider.api_key', ''),
                timeout: (int) config('compliance.kyc_provider.timeout', 20),
            );
        }

        if ($driver === 'manual') {
            return new ManualKycProvider;
        }

        return new ReviewKycProvider;
    }
}
