<?php

namespace App\Support;

final class OrderCreationResult
{
    /**
     * @param array<int, string> $instructions
     */
    public function __construct(
        public readonly \App\Models\PaymentOrder $order,
        public readonly string $managementToken,
        public readonly string $publicToken,
        public readonly array $instructions = [],
    ) {}
}
