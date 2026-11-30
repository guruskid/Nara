<?php

namespace App\Services\Compliance\Chargebacks;

use App\Services\Compliance\Chargebacks\Contracts\ChargebackProviderInterface;
use App\Services\Compliance\Chargebacks\Providers\GenericChargebackProvider;

final class ChargebackProviderManager
{
    public function for(string $provider): ?ChargebackProviderInterface
    {
        $config = config('chargebacks.providers.'.$provider);

        if (! is_array($config)) {
            return null;
        }

        return new GenericChargebackProvider($provider, $config);
    }
}
