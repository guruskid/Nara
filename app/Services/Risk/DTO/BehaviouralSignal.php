<?php

namespace App\Services\Risk\DTO;

final class BehaviouralSignal
{
    /**
     * @param  array<int, string>  $reasons
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly int $score,
        public readonly array $reasons = [],
        public readonly array $raw = [],
    ) {}
}
