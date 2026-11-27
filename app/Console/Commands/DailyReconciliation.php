<?php

namespace App\Console\Commands;

use App\Enums\CollectionStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrder;
use App\Models\Payout;
use App\Models\ReconciliationReport;
use App\Models\WebhookEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class DailyReconciliation extends Command
{
    protected $signature = 'nara:daily-reconciliation {--date= : Date to report (Y-m-d), defaults to yesterday}';

    protected $description = 'Generate and email a daily collections, settlement and payout reconciliation report';

    public function handle(): int
    {
        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'))
            : now()->subDay();
        $start = $date->copy()->startOfDay();
        $end = $date->copy()->endOfDay();

        $collections = DB::table('collections')
            ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('currency, count(*) as count, sum(amount_minor) as total')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->currency => ['count' => (int) $row->count, 'minor' => (int) $row->total]])
            ->all();

        $commissions = DB::table('commissions')
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('currency, sum(commission_minor) as commission, sum(provider_fee_minor) as fees')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->currency => ['commission' => (int) $row->commission, 'fees' => (int) $row->fees]])
            ->all();

        $settled = DB::table('settlements')
            ->where('status', SettlementStatus::Paid->value)
            ->whereBetween('completed_at', [$start, $end])
            ->selectRaw('settlement_currency, count(*) as count, sum(net_minor) as net')
            ->groupBy('settlement_currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->settlement_currency => ['count' => (int) $row->count, 'minor' => (int) $row->net]])
            ->all();

        $payouts = DB::table('payouts')
            ->where('status', PayoutStatus::Successful->value)
            ->whereBetween('completed_at', [$start, $end])
            ->selectRaw('currency, count(*) as count, sum(amount_minor) as total')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->currency => ['count' => (int) $row->count, 'minor' => (int) $row->total]])
            ->all();

        $reviewOrders = PaymentOrder::query()
            ->where('requires_review', true)
            ->orWhere('status', OrderStatus::RequiresReview->value)
            ->count();

        $unknownPayouts = Payout::query()->whereIn('status', [PayoutStatus::Unknown->value, PayoutStatus::Failed->value])->count();
        $failedWebhooks = WebhookEvent::query()->whereIn('status', ['failed', 'invalid_signature'])->whereBetween('created_at', [$start, $end])->count();

        $metrics = [
            'collections' => $collections,
            'commissions' => $commissions,
            'settlements_paid' => $settled,
            'payouts_successful' => $payouts,
            'open_review_orders' => $reviewOrders,
            'unknown_or_failed_payouts' => $unknownPayouts,
            'failed_webhooks' => $failedWebhooks,
            'period_start' => $start->toIso8601String(),
            'period_end' => $end->toIso8601String(),
        ];

        $status = $reviewOrders > 0 || $unknownPayouts > 0 || $failedWebhooks > 0 ? 'attention' : 'balanced';

        $report = ReconciliationReport::updateOrCreate(
            ['report_date' => $date->toDateString()],
            ['status' => $status, 'metrics' => $metrics, 'generated_at' => now()],
        );

        try {
            Mail::raw(
                "NARA daily reconciliation report\n\nDate: {$date->toDateString()}\nStatus: ".strtoupper($status).
                "\n\nCollections: ".json_encode($collections).
                "\nCommissions: ".json_encode($commissions).
                "\nSettlements paid: ".json_encode($settled).
                "\nPayouts successful: ".json_encode($payouts).
                "\n\nOpen review orders: {$reviewOrders}\nUnknown/failed payouts: {$unknownPayouts}\nFailed webhooks: {$failedWebhooks}",
                fn ($message) => $message->to(config('nara.brand.support_email'))->subject('[NARA] Daily reconciliation · '.$date->toDateString()),
            );
        } catch (\Throwable $exception) {
            Log::warning('Daily reconciliation email failed', ['message' => $exception->getMessage()]);
        }

        $this->info('Reconciliation report generated for '.$date->toDateString().' with status '.$status.'.');

        return self::SUCCESS;
    }
}
