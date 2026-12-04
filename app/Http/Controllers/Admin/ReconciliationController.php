<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\CollectionAttempt;
use App\Models\PaymentOrder;
use App\Models\Payout;
use App\Models\ReconciliationException;
use App\Models\ReconciliationReport;
use App\Models\WebhookEvent;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\File;
use Illuminate\View\View;

class ReconciliationController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        return view('admin.reconciliation.index', [
            'reviewOrders' => PaymentOrder::query()
                ->where('requires_review', true)
                ->orWhere('status', OrderStatus::RequiresReview->value)
                ->latest()
                ->paginate(15, ['*'], 'orders_page'),
            'unmatched' => CollectionAttempt::query()
                ->whereIn('status', ['unmatched', 'mismatch', 'late', 'failed', 'review', 'misrouted'])
                ->latest('created_at')
                ->paginate(15, ['*'], 'attempts_page'),
            'problemPayouts' => Payout::query()
                ->whereIn('status', [PayoutStatus::Unknown->value, PayoutStatus::Failed->value, PayoutStatus::Reversed->value])
                ->latest()
                ->paginate(15, ['*'], 'payouts_page'),
            'webhookFailures' => WebhookEvent::query()
                ->whereIn('status', ['failed', 'invalid_signature'])
                ->latest()
                ->limit(10)
                ->get(),
            'reports' => ReconciliationReport::query()->latest('report_date')->limit(7)->get(),
            'exceptions' => ReconciliationException::query()
                ->with(['order', 'assignedTo'])
                ->where('status', 'open')
                ->latest()
                ->paginate(25, ['*'], 'exceptions_page'),
        ]);
    }

    public function importProviderStatement(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'max:40'],
            'statement' => ['required', File::types(['csv', 'txt'])->max(10240)],
        ]);

        $handle = fopen($validated['statement']->getRealPath(), 'rb');
        $headers = fgetcsv($handle);

        if (! is_array($headers)) {
            fclose($handle);

            return back()->withErrors(['statement' => 'The provider statement is empty.']);
        }

        $headers = array_map(fn (mixed $header): string => strtolower(trim((string) $header)), $headers);
        $required = ['provider_reference', 'amount_minor', 'currency', 'status'];
        $missing = array_values(array_diff($required, $headers));

        if ($missing !== []) {
            fclose($handle);

            return back()->withErrors(['statement' => 'Missing columns: '.implode(', ', $missing).'.']);
        }

        $indexes = array_flip($headers);
        $rows = $matched = $unmatched = $mismatched = $invalid = 0;
        $exceptionRows = [];

        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || count(array_filter($row, fn (mixed $value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $rows++;
            $reference = trim((string) ($row[$indexes['provider_reference']] ?? ''));
            $amount = filter_var($row[$indexes['amount_minor']] ?? null, FILTER_VALIDATE_INT);
            $currency = strtoupper(trim((string) ($row[$indexes['currency']] ?? '')));
            $status = strtolower(trim((string) ($row[$indexes['status']] ?? '')));

            if ($reference === '' || $amount === false || $amount < 0 || $currency === '' || $status === '') {
                $invalid++;
                $exceptionRows[] = [
                    'reference' => $reference !== '' ? $reference : 'row-'.$rows,
                    'amount' => is_int($amount) ? $amount : null,
                    'currency' => $currency ?: null,
                    'provider_status' => $status ?: null,
                    'type' => 'invalid',
                    'details' => 'Required statement fields are missing or invalid.',
                ];

                continue;
            }

            $collection = Collection::query()
                ->where('provider', $validated['provider'])
                ->where(function ($query) use ($reference): void {
                    $query->where('provider_reference', $reference)->orWhere('provider_transaction_id', $reference);
                })
                ->first();
            $payout = Payout::query()->where('provider_reference', $reference)->first();

            if ($collection === null && $payout === null) {
                $unmatched++;
                $exceptionRows[] = [
                    'reference' => $reference,
                    'amount' => $amount,
                    'currency' => $currency,
                    'provider_status' => $status,
                    'type' => 'unmatched',
                    'details' => 'No NARA collection or payout matched this provider reference.',
                ];

                continue;
            }

            $recordedAmount = $collection?->amount_minor ?? $payout?->amount_minor;
            $recordedCurrency = $collection?->currency?->value ?? $payout?->currency?->value;

            if ((int) $recordedAmount !== (int) $amount || (string) $recordedCurrency !== $currency) {
                $mismatched++;
                $exceptionRows[] = [
                    'reference' => $reference,
                    'amount' => $amount,
                    'currency' => $currency,
                    'provider_status' => $status,
                    'type' => 'mismatch',
                    'collection_id' => $collection?->id,
                    'payout_id' => $payout?->id,
                    'payment_order_id' => $collection?->payment_order_id ?? $payout?->settlement?->payment_order_id,
                    'details' => sprintf('Statement reported %s %s; NARA recorded %s %s.', $amount, $currency, $recordedAmount ?? 'unknown', $recordedCurrency ?? 'unknown'),
                ];

                continue;
            }

            $matched++;
        }

        fclose($handle);

        $report = ReconciliationReport::query()->updateOrCreate(
            ['report_date' => now()->toDateString()],
            [
                'status' => ($unmatched + $mismatched + $invalid) === 0 ? 'balanced' : 'exceptions',
                'metrics' => [
                    'provider' => $validated['provider'],
                    'source' => 'provider_statement_upload',
                    'rows' => $rows,
                    'matched' => $matched,
                    'unmatched' => $unmatched,
                    'mismatched' => $mismatched,
                    'invalid' => $invalid,
                ],
                'generated_at' => now(),
            ],
        );

        foreach ($exceptionRows as $exception) {
            ReconciliationException::query()->updateOrCreate(
                ['provider' => $validated['provider'], 'statement_reference' => $exception['reference']],
                [
                    'reconciliation_report_id' => $report->id,
                    'payment_order_id' => $exception['payment_order_id'] ?? null,
                    'collection_id' => $exception['collection_id'] ?? null,
                    'payout_id' => $exception['payout_id'] ?? null,
                    'statement_amount_minor' => $exception['amount'],
                    'statement_currency' => $exception['currency'],
                    'statement_status' => $exception['provider_status'],
                    'exception_type' => $exception['type'],
                    'details' => $exception['details'],
                ],
            );
        }

        $this->audit->log('reconciliation.provider_statement_imported', 'Imported a provider reconciliation statement.', null, [
            'provider' => $validated['provider'],
            'rows' => $rows,
            'matched' => $matched,
            'unmatched' => $unmatched,
            'mismatched' => $mismatched,
            'invalid' => $invalid,
        ]);

        return back()->with('success', sprintf('Statement imported: %d rows, %d matched, %d unmatched, %d mismatched.', $rows, $matched, $unmatched, $mismatched));
    }
}
