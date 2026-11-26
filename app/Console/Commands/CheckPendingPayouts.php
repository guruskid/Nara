<?php

namespace App\Console\Commands;

use App\Enums\PayoutStatus;
use App\Jobs\VerifyPayoutStatus;
use App\Models\Payout;
use Illuminate\Console\Command;

class CheckPendingPayouts extends Command
{
    protected $signature = 'nara:check-payouts {--limit=100}';

    protected $description = 'Poll the payment provider for unresolved payout statuses';

    public function handle(): int
    {
        $payouts = Payout::query()
            ->whereIn('status', [
                PayoutStatus::Pending->value,
                PayoutStatus::Initiated->value,
                PayoutStatus::Processing->value,
                PayoutStatus::Unknown->value,
            ])
            ->where(function ($query): void {
                $query->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinutes(5));
            })
            ->orderBy('last_checked_at')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($payouts as $payout) {
            VerifyPayoutStatus::dispatch($payout->id, max(2, $payout->attempts + 1))->onQueue('payouts');
        }

        $this->info("Queued {$payouts->count()} payout status check(s).");

        return self::SUCCESS;
    }
}
