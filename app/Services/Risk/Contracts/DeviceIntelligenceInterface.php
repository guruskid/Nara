<?php

namespace App\Services\Risk\Contracts;

use App\Services\Risk\DTO\DeviceAssessment;

interface DeviceIntelligenceInterface
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $signals
     */
    public function assess(array $signals): DeviceAssessment;
}
