<?php

namespace App\Listeners;

use App\Events\PaymentReceived;
use App\Mail\PayerReceipt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendPayerReceipt implements ShouldQueue
{
    public string $queue = 'notifications';

    public function handle(PaymentReceived $event): void
    {
        $email = $event->order->payerEmail();

        if (blank($email)) {
            return;
        }

        try {
            Mail::to($email)->send(new PayerReceipt($event->order->refresh()));
        } catch (\Throwable $exception) {
            Log::warning('Payer receipt email failed', [
                'order_id' => $event->order->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
