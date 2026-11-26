<?php

namespace App\Events;

use App\Models\Collection;
use App\Models\PaymentOrder;
use Illuminate\Foundation\Events\Dispatchable;

final class PaymentReceived
{
    use Dispatchable;

    public function __construct(
        public readonly PaymentOrder $order,
        public readonly Collection $collection,
    ) {}
}
