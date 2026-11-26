<?php

namespace App\Events;

use App\Models\PaymentOrder;
use App\Models\Payout;
use App\Models\Settlement;
use Illuminate\Foundation\Events\Dispatchable;

final class SettlementFailed
{
    use Dispatchable;

    public function __construct(
        public readonly PaymentOrder $order,
        public readonly Settlement $settlement,
        public readonly Payout $payout,
        public readonly string $reason,
    ) {}
}
