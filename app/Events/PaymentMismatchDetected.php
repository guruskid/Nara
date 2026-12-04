<?php

namespace App\Events;

use App\Models\PaymentOrder;
use App\Support\Money;
use Illuminate\Foundation\Events\Dispatchable;

final class PaymentMismatchDetected
{
    use Dispatchable;

    public function __construct(
        public readonly PaymentOrder $order,
        public readonly Money $received,
        public readonly string $reason = 'mismatch',
    ) {}
}
