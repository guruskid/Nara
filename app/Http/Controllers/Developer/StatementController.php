<?php

namespace App\Http\Controllers\Developer;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StatementController extends Controller
{
    public function index(Request $request): View
    {
        [$month, $start, $end] = $this->period($request);
        $orders = $this->orders($request, $start, $end);

        return view('developer.statements', [
            'month' => $month,
            'orders' => $orders,
            'summary' => $this->summary($orders),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [, $start, $end] = $this->period($request);
        $orders = $this->orders($request, $start, $end);
        $filename = 'nara-settlement-'.$start->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($orders): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Reference', 'Status', 'Collection currency', 'Requested', 'Collected',
                'Commission', 'Provider fee', 'Net payout', 'Settlement currency',
                'Paid at', 'Settled at', 'Payout reference',
            ]);

            foreach ($orders as $order) {
                fputcsv($handle, [
                    $order->public_reference,
                    $order->status->value,
                    $order->collection_currency->value,
                    $order->collection_amount ?? '',
                    $order->collectionMoney()->toDecimal(),
                    $order->commissionMoney()->toDecimal(),
                    $order->providerFeeMoney()->toDecimal(),
                    $order->netSettlementMoney()?->toDecimal() ?? '',
                    $order->settlement_currency->value,
                    $order->paid_at?->toIso8601String() ?? '',
                    $order->settled_at?->toIso8601String() ?? '',
                    $order->settlement?->payout_reference ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: string, 1: Carbon, 2: Carbon}
     */
    private function period(Request $request): array
    {
        $month = (string) $request->query('month', now()->format('Y-m'));

        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            $month = now()->format('Y-m');
        }

        $start = Carbon::createFromFormat('Y-m', $month)->startOfMonth();

        return [$month, $start, $start->copy()->endOfMonth()];
    }

    /**
     * @return Collection<int, PaymentOrder>
     */
    private function orders(Request $request, Carbon $start, Carbon $end): Collection
    {
        /** @var User $user */
        $user = $request->user();
        $clientIds = $user->accessibleApiClients()->pluck('id');

        return PaymentOrder::query()
            ->with(['settlement'])
            ->whereIn('api_client_id', $clientIds)
            ->where('status', OrderStatus::Settled->value)
            ->whereBetween('settled_at', [$start, $end])
            ->latest('settled_at')
            ->get();
    }

    /**
     * @param  Collection<int, PaymentOrder>  $orders
     * @return array{count: int, gross_minor: int, commission_minor: int, provider_fee_minor: int, net_minor: int, currency: string}
     */
    private function summary(Collection $orders): array
    {
        $currency = (string) ($orders->first()?->settlement_currency->value ?? 'NGN');

        return [
            'count' => $orders->count(),
            'gross_minor' => (int) $orders->sum(fn (PaymentOrder $order): int => (int) ($order->net_settlement_amount_minor ?? 0) + (int) $order->commission_amount_minor + (int) $order->provider_fee_minor),
            'commission_minor' => (int) $orders->sum(fn (PaymentOrder $order): int => (int) $order->commission_amount_minor),
            'provider_fee_minor' => (int) $orders->sum(fn (PaymentOrder $order): int => (int) $order->provider_fee_minor),
            'net_minor' => (int) $orders->sum(fn (PaymentOrder $order): int => (int) ($order->net_settlement_amount_minor ?? 0)),
            'currency' => $currency,
        ];
    }
}
