<?php

namespace App\Services\Risk;

use App\Services\Risk\Contracts\DeviceIntelligenceInterface;
use App\Services\Risk\Providers\HttpDeviceIntelligence;
use App\Services\Risk\Providers\LocalDeviceIntelligence;

final class DeviceIntelligenceManager
{
    public function driver(): DeviceIntelligenceInterface
    {
        if (config('network.device.driver') === 'http') {
            return new HttpDeviceIntelligence(
                endpoint: (string) config('network.device.endpoint', ''),
                apiKey: (string) config('network.device.api_key', ''),
                timeout: (int) config('network.device.timeout', 10),
            );
        }

        return new LocalDeviceIntelligence;
    }
}
