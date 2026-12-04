<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CollectionStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use App\Models\PaymentRecovery;
use App\Models\Payout;
use App\Models\ReconciliationReport;
use App\Models\Refund;
use App\Models\Settlement;
use App\Models\SettlementHold;
use App\Models\WebhookEvent;
use App\Services\Admin\EmergencyControlService;
use App\Services\Payments\ProviderHealthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $applyDate = function ($query, string $column = 'created_at') use ($from, $to) {
            return $query
                ->when($from !== null, fn ($query) => $query->whereDate($column, '>=', $from))
                ->when($to !== null, fn ($query) => $query->whereDate($column, '<=', $to));
        };

        $orders = PaymentOrder::query();

        $stats = [
            'total_orders' => (clone $orders)->count(),
            'awaiting' => (clone $orders)->where('status', OrderStatus::AwaitingPayment->value)->count(),
            'paid' => (clone $orders)->whereNotNull('paid_at')->count(),
            'settled' => (clone $orders)->where('status', OrderStatus::Settled->value)->count(),
            'paid_not_settled' => (clone $orders)->whereNotNull('paid_at')->where('status', '!=', OrderStatus::Settled->value)->count(),
            'expired' => (clone $orders)->where('status', OrderStatus::Expired->value)->count(),
            'review' => (clone $orders)->where('requires_review', true)->count(),
            'pending_payouts' => $applyDate(Payout::query()->whereIn('status', [
                PayoutStatus::Pending->value, PayoutStatus::Initiated->value,
                PayoutStatus::Processing->value, PayoutStatus::Unknown->value,
            ]))->count(),
            'failed_payouts' => $applyDate(Payout::query()->where('status', PayoutStatus::Failed->value))->count(),
            'webhook_failures' => $applyDate(WebhookEvent::query()->whereIn('status', ['failed', 'invalid_signature']))->count(),
            'active_holds' => $applyDate(SettlementHold::query()->where('hold_status', 'active'))->count(),
            'held_settlements' => $applyDate(Settlement::query()->where('status', SettlementStatus::OnHold->value))->count(),
            'ready_settlements' => $applyDate(Settlement::query()->whereIn('status', [SettlementStatus::Ready->value, SettlementStatus::PayoutQueued->value, SettlementStatus::PayoutProcessing->value]))->count(),
            'unmatched_recoveries' => $applyDate(PaymentRecovery::query()->whereIn('status', ['unmatched', 'investigating']))->count(),
            'stale_recoveries' => $applyDate(PaymentRecovery::query()
                ->whereIn('status', ['unmatched', 'investigating'])
                ->whereNotNull('sla_due_at')
                ->where('sla_due_at', '<', now()))->count(),
            'refunds' => $applyDate(Refund::query())->count(),
            'reconciliation_exceptions' => $applyDate(ReconciliationReport::query()->where('status', '!=', 'balanced'), 'created_at')->count(),
        ];

        $collections = $applyDate(DB::table('collections')
            ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value]))
            ->selectRaw('currency, sum(amount_minor) as total, count(*) as count')
            ->groupBy('currency')
            ->get();

        $commissions = $applyDate(DB::table('commissions'))
            ->selectRaw('currency, sum(commission_minor) as total')
            ->groupBy('currency')
            ->pluck('total', 'currency');

        $settled = $applyDate(DB::table('settlements')->where('status', SettlementStatus::Paid->value))
            ->selectRaw('settlement_currency, sum(net_minor) as total')
            ->groupBy('settlement_currency')
            ->pluck('total', 'settlement_currency');

        $conversions = $applyDate(DB::table('currency_conversions')->whereIn('status', ['completed', 'successful']))
            ->selectRaw('source_currency, destination_currency, count(*) as count, sum(source_amount_minor) as source_total, sum(destination_amount_minor) as destination_total')
            ->groupBy('source_currency', 'destination_currency')
            ->get();

        $oldestReview = PaymentOrder::query()
            ->where(function ($query): void {
                $query->where('requires_review', true)
                    ->orWhere('status', OrderStatus::RequiresReview->value);
            })
            ->where('status', '!=', OrderStatus::Expired->value)
            ->whereNull('archived_at')
            ->orderBy('updated_at')
            ->first();

        $unknownPayouts = Payout::query()
            ->whereIn('status', [PayoutStatus::Unknown->value, PayoutStatus::Processing->value])
            ->count();

        $recentOrders = $applyDate(PaymentOrder::query())->latest()->limit(8)->get();
        $exceptions = PaymentOrder::query()
            ->where(function ($query): void {
                $query->where('requires_review', true)
                    ->orWhere('status', OrderStatus::RequiresReview->value);
            })
            ->where('status', '!=', OrderStatus::Expired->value)
            ->whereNull('archived_at')
            ->latest()
            ->limit(6)
            ->get();

        $dailyCollections = DB::table('collections')
            ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
            ->when($from !== null, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->where('created_at', '>=', now()->subDays(14))
            ->selectRaw('date(created_at) as day, currency, sum(amount_minor) as total')
            ->groupBy('day', 'currency')
            ->orderBy('day')
            ->get()
            ->groupBy('day');

        $providers = collect((array) config('payments.providers', []))->keys()->all();
        $providerHealth = app(ProviderHealthService::class)->statuses($providers);
        $emergencyControls = collect(EmergencyControlService::CONTROLS)->map(
            fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
                'enabled' => app(EmergencyControlService::class)->enabled($key),
            ],
        )->filter(fn (array $control): bool => $control['enabled'])->values();

        return view('admin.dashboard', compact(
            'stats', 'collections', 'commissions', 'settled', 'conversions',
            'recentOrders', 'exceptions', 'dailyCollections', 'oldestReview', 'unknownPayouts',
            'providerHealth', 'emergencyControls', 'from', 'to'
        ));
    }
}
