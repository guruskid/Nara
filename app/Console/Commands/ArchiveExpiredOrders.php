<?php

namespace App\Console\Commands;

use App\Models\PaymentOrder;
use App\Services\Orders\OrderService;
use App\Services\SettingService;
use Illuminate\Console\Command;

class ArchiveExpiredOrders extends Command
{
    protected $signature = 'nara:archive-expired-orders {--limit=200 : Maximum orders to archive in one run}';

    protected $description = 'Archive expired unpaid requests after the keep-alive grace period';

    public function handle(OrderService $orders, SettingService $settings): int
    {
        $cutoff = now()->subMinutes($settings->expiryGraceMinutes());
        $archived = 0;

        PaymentOrder::query()
            ->expiredUnarchived()
            ->where(function ($query) use ($cutoff): void {
                $query->where('expiry_notice_sent_at', '<=', $cutoff)
                    ->orWhere(function ($query) use ($cutoff): void {
                        $query->whereNull('expiry_notice_sent_at')
                            ->where('payment_expires_at', '<=', $cutoff);
                    });
            })
            ->orderBy('payment_expires_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (PaymentOrder $order) use ($orders, &$archived): void {
                if ($orders->archive($order)) {
                    $archived++;
                    $this->line("Archived {$order->public_reference}");
                }
            });

        $this->info("Archived {$archived} expired order(s).");

        return self::SUCCESS;
    }
}
