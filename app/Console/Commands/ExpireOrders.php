<?php

namespace App\Console\Commands;

use App\Events\OrderExpired;
use App\Models\PaymentOrder;
use App\Services\Notifications\NotificationService;
use App\Services\Orders\OrderService;
use App\Services\SettingService;
use Illuminate\Console\Command;

class ExpireOrders extends Command
{
    protected $signature = 'nara:expire-orders {--limit=200}';

    protected $description = 'Expire unpaid NARA payment orders and close provider accounts where supported';

    public function handle(OrderService $orders, NotificationService $notifications, SettingService $settings): int
    {
        $expired = 0;
        $maxExtensions = $settings->maxExtensions();
        $graceDays = $settings->expiryGraceDays();
        $options = $settings->keepAliveOptions();

        PaymentOrder::query()
            ->expiredCandidate()
            ->orderBy('payment_expires_at')
            ->limit((int) $this->option('limit'))
            ->get()
            ->each(function (PaymentOrder $order) use ($orders, $notifications, $settings, $maxExtensions, $options, &$expired): void {
                if ($orders->expire($order)) {
                    $expired++;
                    $refreshed = $order->refresh();
                    event(new OrderExpired($refreshed));

                    $template = $refreshed->extension_count < $maxExtensions
                        ? 'order_expired_keep_alive'
                        : 'order_expired';

                    $notifications->send($refreshed, $template, [
                        'reference' => $refreshed->public_reference,
                        'expires_at' => $refreshed->payment_expires_at?->format('j M Y, g:ia'),
                        'grace_days' => $settings->expiryGraceDays(),
                        'grace_minutes' => $settings->expiryGraceMinutes(),
                        'keep_alive_url' => $refreshed->keepAliveUrl(),
                        'keep_alive_options' => $options,
                    ]);

                    if ($template === 'order_expired_keep_alive'
                        && $refreshed->expiry_notice_sent_at === null
                        && $notifications->emailWasSent($refreshed, $template)) {
                        $refreshed->update(['expiry_notice_sent_at' => now()]);
                    }

                    $this->line("Expired {$refreshed->public_reference}");
                }
            });

        $this->info("Expired {$expired} order(s).");

        return self::SUCCESS;
    }
}
