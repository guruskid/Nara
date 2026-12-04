<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\PaymentOrder;
use App\Notifications\NaraOrderNotification;
use App\Services\SettingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

final class NotificationService
{
    public function __construct(
        private readonly SettingService $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function send(PaymentOrder $order, string $template, array $data = []): void
    {
        $this->sendEmail($order, $template, $data);
        $this->sendSms($order, $template, $data);
        $this->sendWhatsApp($order, $template, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendEmail(PaymentOrder $order, string $template, array $data): void
    {
        if (! $this->settings->bool('email_notifications_enabled', (bool) config('nara.notifications.email_enabled'))) {
            return;
        }

        $email = $order->creatorEmail();

        if (blank($email)) {
            return;
        }

        if ($this->alreadySent($order, $template, 'email')) {
            return;
        }

        try {
            Notification::route('mail', $email)->notify(new NaraOrderNotification($template, $order, $data));

            NotificationLog::create([
                'payment_order_id' => $order->id,
                'channel' => 'email',
                'recipient' => $email,
                'template' => $template,
                'status' => 'sent',
                'payload' => $data,
                'sent_at' => now(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Log::error('NARA email notification failed', [
                'order_id' => $order->id,
                'template' => $template,
                'message' => $exception->getMessage(),
            ]);

            NotificationLog::create([
                'payment_order_id' => $order->id,
                'channel' => 'email',
                'recipient' => $email,
                'template' => $template,
                'status' => 'failed',
                'payload' => $data,
                'error' => mb_substr($exception->getMessage(), 0, 1000),
                'created_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendSms(PaymentOrder $order, string $template, array $data): void
    {
        if (! $this->settings->bool('sms_notifications_enabled', (bool) config('nara.notifications.sms_enabled'))) {
            return;
        }

        $phone = $order->creatorPhone();
        $endpoint = (string) config('nara.notifications.sms_endpoint');

        if (blank($phone) || blank($endpoint) || $this->alreadySent($order, $template, 'sms')) {
            return;
        }

        $this->sendGenericChannel('sms', $phone, $endpoint, $template, $order, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendWhatsApp(PaymentOrder $order, string $template, array $data): void
    {
        if (! $this->settings->bool('whatsapp_notifications_enabled', (bool) config('nara.notifications.whatsapp_enabled'))) {
            return;
        }

        $phone = $order->creatorPhone();
        $endpoint = (string) config('nara.notifications.whatsapp_endpoint');

        if (blank($phone) || blank($endpoint) || $this->alreadySent($order, $template, 'whatsapp')) {
            return;
        }

        $this->sendGenericChannel('whatsapp', $phone, $endpoint, $template, $order, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function sendGenericChannel(
        string $channel,
        string $recipient,
        string $endpoint,
        string $template,
        PaymentOrder $order,
        array $data,
    ): void {
        $message = $this->messageText($template, $order, $data);

        try {
            $response = Http::timeout(10)->withHeaders([
                'Authorization' => 'Bearer '.(string) config('nara.notifications.sms_api_key'),
                'Accept' => 'application/json',
            ])->post($endpoint, [
                'to' => $recipient,
                'message' => $message,
                'template' => $template,
                'sender' => config('nara.notifications.sms_sender'),
            ]);

            if ($response->failed()) {
                throw new \RuntimeException('HTTP '.$response->status());
            }

            NotificationLog::create([
                'payment_order_id' => $order->id,
                'channel' => $channel,
                'recipient' => $recipient,
                'template' => $template,
                'status' => 'sent',
                'payload' => $data,
                'sent_at' => now(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            NotificationLog::create([
                'payment_order_id' => $order->id,
                'channel' => $channel,
                'recipient' => $recipient,
                'template' => $template,
                'status' => 'failed',
                'payload' => $data,
                'error' => mb_substr($exception->getMessage(), 0, 1000),
                'created_at' => now(),
            ]);
        }
    }

    public function emailWasSent(PaymentOrder $order, string $template): bool
    {
        return $this->alreadySent($order, $template, 'email');
    }

    private function alreadySent(PaymentOrder $order, string $template, string $channel): bool
    {
        return NotificationLog::query()
            ->where('payment_order_id', $order->id)
            ->where('template', $template)
            ->where('channel', $channel)
            ->where('status', 'sent')
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function messageText(string $template, PaymentOrder $order, array $data): string
    {
        $amount = $order->isOpenAmount() && ! $order->paid_at ? 'an open amount' : $order->collectionMoney()->format();
        $payout = $order->netSettlementMoney()?->format();

        return match ($template) {
            'payment_received' => "NARA: We received {$amount} for {$order->public_reference}. Settlement is being processed.",
            'settlement_initiated' => "NARA: We have sent {$payout} to your bank for {$order->public_reference}. Confirmation is pending.",
            'settlement_successful' => "NARA: {$payout} has been sent to your bank for {$order->public_reference}.",
            'settlement_failed' => "NARA: Settlement for {$order->public_reference} needs attention. Please contact support.",
            'order_expiring' => "NARA: Payment request {$order->public_reference} expires soon. Ask your payer to send before the deadline.",
            'order_expired' => "NARA: Payment request {$order->public_reference} has expired.",
            'order_kept_alive' => "NARA: Payment request {$order->public_reference} is active again until {$data['expires_at']}.",
            'order_expired_keep_alive' => "NARA: Payment request {$order->public_reference} expired without payment. Keep it alive from your private link if you still need it.",
            'payment_mismatch' => "NARA: A payment for {$order->public_reference} needs review.",
            'payment_late' => "NARA: A late payment for {$order->public_reference} was received after expiry and is under manual review. No settlement has been made.",
            default => "NARA: Update for payment request {$order->public_reference}.",
        };
    }
}
