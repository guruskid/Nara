<?php

namespace App\Console\Commands;

use App\Models\PaymentOrder;
use App\Services\Notifications\NotificationService;
use App\Services\SettingService;
use Illuminate\Console\Command;

class SendExpiryNotices extends Command
{
    protected $signature = 'nara:expiry-notices {--limit=200 : Maximum notices to send in one run}';

    protected $description = 'Email creators whose unpaid request expired, with a keep-alive option';

    public function handle(NotificationService $notifications, SettingService $settings): int
    {
        $maxExtensions = $settings->maxExtensions();
        $options = $settings->keepAliveOptions();
        $sent = 0;

        PaymentOrder::query()
            ->expiredUnarchived()
            ->whereNull('expiry_notice_sent_at')
            ->orderBy('payment_expires_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (PaymentOrder $order) use ($notifications, $settings, $maxExtensions, $options, &$sent): void {
                if ($order->hasReceivedPayment() || ! $order->canBeKeptAlive()) {
                    return;
                }

                $template = $order->extension_count < $maxExtensions
                    ? 'order_expired_keep_alive'
                    : 'order_expired';

                if ($notifications->emailDeliveryFailedPermanently($order, $template)) {
                    $order->update(['expiry_notice_sent_at' => now()]);
                    $this->warn("Skipped {$order->public_reference}: permanent email delivery failure.");

                    return;
                }

                $notifications->send($order, $template, [
                    'reference' => $order->public_reference,
                    'expires_at' => $order->payment_expires_at?->format('j M Y, g:ia'),
                    'grace_days' => $settings->expiryGraceDays(),
                    'grace_minutes' => $settings->expiryGraceMinutes(),
                    'keep_alive_url' => $order->keepAliveUrl(),
                    'keep_alive_options' => $options,
                ]);

                if ($template === 'order_expired_keep_alive'
                    && $notifications->emailWasSent($order, $template)) {
                    $order->update(['expiry_notice_sent_at' => now()]);
                    $sent++;
                    $this->line("Notified {$order->public_reference}");
                }
            });

        $this->info("Sent {$sent} expiry notice(s).");

        return self::SUCCESS;
    }
}
