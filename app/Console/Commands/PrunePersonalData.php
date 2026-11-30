<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\PaymentOrder;
use Illuminate\Console\Command;

class PrunePersonalData extends Command
{
    protected $signature = 'nara:prune-personal-data {--days=365 : Anonymise terminal orders older than this} {--force : Actually write changes}';

    protected $description = 'Anonymise payer and creator contact details on old terminal payment orders';

    public function handle(): int
    {
        $days = max(30, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $query = PaymentOrder::query()
            ->where('created_at', '<', $cutoff)
            ->whereIn('status', [
                OrderStatus::Settled->value,
                OrderStatus::Expired->value,
                OrderStatus::Cancelled->value,
                OrderStatus::Failed->value,
            ])
            ->whereDoesntHave('legalHolds', fn ($query) => $query->where('status', 'active'))
            ->where(function ($query): void {
                $query->whereNotNull('creator_email_encrypted')
                    ->orWhereNotNull('creator_phone_encrypted')
                    ->orWhereNotNull('payer_email_encrypted');
            });

        $count = (clone $query)->count();

        if (! $this->option('force')) {
            $this->info("Would anonymise {$count} order(s) older than {$days} days. Re-run with --force to apply.");

            return self::SUCCESS;
        }

        $updated = 0;

        $query->chunkById(200, function ($orders) use (&$updated): void {
            foreach ($orders as $order) {
                $order->forceFill([
                    'creator_email_encrypted' => null,
                    'creator_email_hash' => null,
                    'creator_phone_encrypted' => null,
                    'payer_email_encrypted' => null,
                    'payer_email_hash' => null,
                    'metadata' => null,
                ])->save();

                $updated++;
            }
        });

        $this->info("Anonymised {$updated} order(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
