<?php

namespace App\Console\Commands;

use App\Models\PaymentRecovery;
use App\Services\Admin\AdminAlertService;
use Illuminate\Console\Command;

class AlertStaleRecoveries extends Command
{
    protected $signature = 'nara:alert-stale-recoveries';

    protected $description = 'Alert operations about recovery records that have breached their SLA';

    public function handle(AdminAlertService $alerts): int
    {
        $repeatHours = max(1, (int) config('nara.recovery.stale_alert_repeat_hours', 12));
        $recoveries = PaymentRecovery::query()
            ->whereIn('status', ['unmatched', 'investigating'])
            ->whereNotNull('sla_due_at')
            ->where('sla_due_at', '<', now())
            ->where(function ($query) use ($repeatHours): void {
                $query->whereNull('last_alerted_at')
                    ->orWhere('last_alerted_at', '<', now()->subHours($repeatHours));
            })
            ->get();

        foreach ($recoveries as $recovery) {
            $alerts->send('Payment recovery SLA breached', [
                'Recovery: #'.$recovery->id,
                'Provider: '.$recovery->provider,
                'Amount: '.$recovery->amount_minor.' '.$recovery->currency?->value,
                'Order: '.$recovery->order_reference,
                'SLA due: '.$recovery->sla_due_at?->toIso8601String(),
            ]);

            $recovery->update(['last_alerted_at' => now()]);
        }

        $this->info('Alerted '.$recoveries->count().' stale recovery record(s).');

        return self::SUCCESS;
    }
}
