<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\PaymentOrder;
use App\Services\Notifications\NotificationService;
use Illuminate\Console\Command;

class SendExpiryReminders extends Command
{
    protected $signature = 'nara:expiry-reminders {--minutes=30 : Remind when expiry is within this many minutes}';

    protected $description = 'Email creators whose unpaid payment requests are about to expire';

    public function handle(NotificationService $notifications): int
    {
        $minutes = max(5, (int) $this->option('minutes'));

        $orders = PaymentOrder::query()
            ->where('status', OrderStatus::AwaitingPayment->value)
            ->whereNull('expiry_reminder_sent_at')
            ->whereBetween('payment_expires_at', [now(), now()->addMinutes($minutes)])
            ->limit(200)
            ->get();

        foreach ($orders as $order) {
            $notifications->send($order, 'order_expiring', [
                'expires_at' => $order->payment_expires_at->format('j M Y, g:ia'),
            ]);
            $order->update(['expiry_reminder_sent_at' => now()]);
        }

        $this->info("Sent {$orders->count()} expiry reminder(s).");

        return self::SUCCESS;
    }
}
