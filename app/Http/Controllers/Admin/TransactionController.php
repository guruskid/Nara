<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        $query = PaymentOrder::query()->with([
            'beneficiary',
            'settlement',
            'collections',
            'virtualAccount',
        ]);

        $search = trim((string) $request->query('q'));

        if ($search !== '') {
            $emailHash = filter_var($search, FILTER_VALIDATE_EMAIL)
                ? hash('sha256', mb_strtolower($search))
                : null;

            $query->where(function ($builder) use ($search, $emailHash): void {
                $builder->where('public_reference', 'like', '%'.$search.'%')
                    ->orWhere('provider_reference', 'like', '%'.$search.'%');

                if ($emailHash !== null) {
                    $builder->orWhere('creator_email_hash', $emailHash);
                }

                $builder->orWhereHas('collections', function ($collection) use ($search): void {
                    $collection->where('provider_transaction_id', 'like', '%'.$search.'%')
                        ->orWhere('transaction_reference', 'like', '%'.$search.'%')
                        ->orWhere('provider_reference', 'like', '%'.$search.'%');
                })->orWhereHas('virtualAccounts', fn ($account) => $account->where('provider_reference', 'like', '%'.$search.'%'))
                    ->orWhereHas('providerTransactions', function ($transaction) use ($search): void {
                        $transaction->where('provider_transaction_id', 'like', '%'.$search.'%')
                            ->orWhere('provider_reference', 'like', '%'.$search.'%');
                    });
            });
        }

        if ($currency = $request->query('currency')) {
            $query->where('collection_currency', $currency);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($settlementStatus = $request->query('settlement_status')) {
            $query->whereHas('settlement', fn ($settlement) => $settlement->where('status', $settlementStatus));
        }

        if ($from = $request->query('from')) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        return view('admin.transactions.index', [
            'transactions' => $query->latest()->paginate(30)->withQueryString(),
            'statuses' => OrderStatus::cases(),
            'settlementStatuses' => SettlementStatus::cases(),
        ]);
    }
}
