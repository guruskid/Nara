<?php

namespace App\Services\Risk\Contracts;

use App\Services\Risk\DTO\BehaviouralSignal;

interface BehaviouralIntelligenceInterface
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $signals
     */
    public function assess(array $signals): BehaviouralSignal;
}
