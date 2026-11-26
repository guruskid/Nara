<?php

namespace App\Console\Commands;

use App\Events\OrderExpired;
use App\Models\PaymentOrder;
use App\Services\Orders\OrderService;
use Illuminate\Console\Command;

class ExpireOrders extends Command
{
    protected $signature = 'nara:expire-orders {--limit=200}';

    protected $description = 'Expire unpaid NARA payment orders and close provider accounts where supported';

    public function handle(OrderService $orders): int
    {
        $expired = 0;

        PaymentOrder::query()
            ->expiredCandidate()
            ->orderBy('payment_expires_at')
            ->limit((int) $this->option('limit'))
            ->get()
            ->each(function (PaymentOrder $order) use ($orders, &$expired): void {
                if ($orders->expire($order)) {
                    $expired++;
                    event(new OrderExpired($order->refresh()));
                    $this->line("Expired {$order->public_reference}");
                }
            });

        $this->info("Expired {$expired} order(s).");

        return self::SUCCESS;
    }
}
