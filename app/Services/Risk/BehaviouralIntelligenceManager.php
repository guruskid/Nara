<?php

namespace App\Services\Risk;

use App\Services\Risk\Contracts\BehaviouralIntelligenceInterface;
use App\Services\Risk\Providers\HttpBehaviouralIntelligence;
use App\Services\Risk\Providers\LocalBehaviouralIntelligence;

final class BehaviouralIntelligenceManager
{
    public function driver(): BehaviouralIntelligenceInterface
    {
        if (config('network.behavioural.driver') === 'http') {
            return new HttpBehaviouralIntelligence(
                endpoint: (string) config('network.behavioural.endpoint', ''),
                apiKey: (string) config('network.behavioural.api_key', ''),
                timeout: (int) config('network.behavioural.timeout', 10),
            );
        }

        return new LocalBehaviouralIntelligence;
    }
}
