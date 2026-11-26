<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CollectionStatus;
use App\Enums\LedgerEntryType;
use App\Http\Controllers\Controller;
use App\Models\FinancialLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);

        return view('admin.reports.index', [
            'from' => $from,
            'to' => $to,
            'collections' => DB::table('collections')
                ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('currency, count(*) as count, sum(amount_minor) as total')
                ->groupBy('currency')
                ->get(),
            'commissions' => DB::table('commissions')
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('currency, count(*) as count, sum(commission_minor) as total, sum(provider_fee_minor) as fees')
                ->groupBy('currency')
                ->get(),
            'settlements' => DB::table('settlements')
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('settlement_currency, status, count(*) as count, sum(net_minor) as total')
                ->groupBy('settlement_currency', 'status')
                ->get(),
            'conversions' => DB::table('currency_conversions')
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('source_currency, destination_currency, status, count(*) as count, sum(source_amount_minor) as source_total, sum(destination_amount_minor) as destination_total')
                ->groupBy('source_currency', 'destination_currency', 'status')
                ->get(),
            'payouts' => DB::table('payouts')
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('currency, status, count(*) as count, sum(amount_minor) as total')
                ->groupBy('currency', 'status')
                ->get(),
            'ledger' => DB::table('financial_ledger')
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('currency, entry_type, sum(debit_minor) as debit, sum(credit_minor) as credit, count(*) as entries')
                ->groupBy('currency', 'entry_type')
                ->orderBy('currency')
                ->get(),
        ]);
    }

    public function ledger(Request $request): View
    {
        [$from, $to] = $this->range($request);

        $query = FinancialLedger::query()->with('order')
            ->whereBetween('created_at', [$from, $to]);

        if ($type = $request->query('type')) {
            $query->where('entry_type', $type);
        }

        if ($currency = $request->query('currency')) {
            $query->where('currency', $currency);
        }

        return view('admin.ledger.index', [
            'entries' => $query->latest('id')->paginate(50)->withQueryString(),
            'from' => $from,
            'to' => $to,
            'types' => LedgerEntryType::cases(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $type = (string) $request->query('type', 'collections');

        return response()->streamDownload(function () use ($type, $from, $to): void {
            $handle = fopen('php://output', 'w');

            match ($type) {
                'commissions' => $this->exportCommissions($handle, $from, $to),
                'settlements' => $this->exportSettlements($handle, $from, $to),
                'payouts' => $this->exportPayouts($handle, $from, $to),
                'conversions' => $this->exportConversions($handle, $from, $to),
                'ledger' => $this->exportLedger($handle, $from, $to),
                default => $this->exportCollections($handle, $from, $to),
            };

            fclose($handle);
        }, 'nara-'.$type.'-'.$from->toDateString().'-'.$to->toDateString().'.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function range(Request $request): array
    {
        $from = $request->filled('from')
            ? Carbon::parse((string) $request->query('from'))->startOfDay()
            : now()->subDays(30)->startOfDay();
        $to = $request->filled('to')
            ? Carbon::parse((string) $request->query('to'))->endOfDay()
            : now()->endOfDay();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /** @param resource $handle */
    private function exportCollections($handle, $from, $to): void
    {
        fputcsv($handle, ['Reference', 'Order', 'Currency', 'Amount minor', 'Amount', 'Status', 'Paid at', 'Created at']);

        DB::table('collections')->with('order')->whereBetween('created_at', [$from, $to])->chunk(500, function ($rows) use ($handle): void {
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->transaction_reference, $row->order?->public_reference, $row->currency->value,
                    $row->amount_minor, $row->amount, $row->status->value,
                    $row->paid_at?->toIso8601String(), $row->created_at?->toIso8601String(),
                ]);
            }
        });
    }

    /** @param resource $handle */
    private function exportCommissions($handle, $from, $to): void
    {
        fputcsv($handle, ['Order', 'Currency', 'Gross minor', 'Commission minor', 'Provider fee minor', 'Net minor', 'Created at']);

        DB::table('commissions')->with('order')->whereBetween('created_at', [$from, $to])->chunk(500, function ($rows) use ($handle): void {
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->order?->public_reference, $row->currency->value, $row->gross_minor,
                    $row->commission_minor, $row->provider_fee_minor, $row->net_minor,
                    $row->created_at?->toIso8601String(),
                ]);
            }
        });
    }

    /** @param resource $handle */
    private function exportSettlements($handle, $from, $to): void
    {
        fputcsv($handle, ['Order', 'Currency', 'Gross minor', 'Commission minor', 'Provider fee minor', 'Net minor', 'Status', 'Payout reference', 'Completed at']);

        DB::table('settlements')->with('order')->whereBetween('created_at', [$from, $to])->chunk(500, function ($rows) use ($handle): void {
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->order?->public_reference, $row->settlement_currency->value, $row->gross_minor,
                    $row->commission_minor, $row->provider_fee_minor, $row->net_minor,
                    $row->status->value, $row->payout_reference, $row->completed_at?->toIso8601String(),
                ]);
            }
        });
    }

    /** @param resource $handle */
    private function exportPayouts($handle, $from, $to): void
    {
        fputcsv($handle, ['Reference', 'Provider reference', 'Currency', 'Amount minor', 'Status', 'Provider', 'Completed at']);

        DB::table('payouts')->whereBetween('created_at', [$from, $to])->chunk(500, function ($rows) use ($handle): void {
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->client_reference, $row->provider_reference, $row->currency->value,
                    $row->amount_minor, $row->status->value, $row->provider,
                    $row->completed_at?->toIso8601String(),
                ]);
            }
        });
    }

    /** @param resource $handle */
    private function exportConversions($handle, $from, $to): void
    {
        fputcsv($handle, ['Order', 'Source', 'Destination', 'Source minor', 'Destination minor', 'Quoted rate', 'Executed rate', 'Status']);

        DB::table('currency_conversions')->with('order')->whereBetween('created_at', [$from, $to])->chunk(500, function ($rows) use ($handle): void {
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->order?->public_reference, $row->source_currency->value, $row->destination_currency->value,
                    $row->source_amount_minor, $row->destination_amount_minor, $row->quoted_rate,
                    $row->executed_rate, $row->status,
                ]);
            }
        });
    }

    /** @param resource $handle */
    private function exportLedger($handle, $from, $to): void
    {
        fputcsv($handle, ['Created at', 'Reference', 'Order', 'Type', 'Currency', 'Debit minor', 'Credit minor', 'Debit account', 'Credit account']);

        DB::table('financial_ledger')->whereBetween('created_at', [$from, $to])->chunk(500, function ($rows) use ($handle): void {
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->created_at?->toIso8601String(), $row->transaction_reference, $row->order?->public_reference,
                    $row->entry_type->value, $row->currency->value, $row->debit_minor, $row->credit_minor,
                    $row->debit_account, $row->credit_account,
                ]);
            }
        });
    }
}
