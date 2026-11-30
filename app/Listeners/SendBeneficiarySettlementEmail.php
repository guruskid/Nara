<?php

namespace App\Listeners;

use App\Events\SettlementCompleted;
use App\Mail\BeneficiarySettlementCompleted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendBeneficiarySettlementEmail implements ShouldQueue
{
    public string $queue = 'notifications';

    public bool $afterCommit = true;

    public function handle(SettlementCompleted $event): void
    {
        $email = $event->order->beneficiary?->email();

        if (blank($email)) {
            return;
        }

        try {
            Mail::to($email)->send(new BeneficiarySettlementCompleted($event->order->refresh()));
        } catch (\Throwable $exception) {
            Log::warning('Beneficiary settlement email failed', ['order_id' => $event->order->id, 'message' => $exception->getMessage()]);
        }
    }
}
