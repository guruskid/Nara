<?php

namespace App\Events;

use App\Models\PaymentOrder;
use Illuminate\Foundation\Events\Dispatchable;

final class OrderCreated
{
    use Dispatchable;

    public function __construct(public readonly PaymentOrder $order) {}
}
