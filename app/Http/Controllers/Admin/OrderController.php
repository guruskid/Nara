<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolveOrderRequest;
use App\Jobs\ProcessSuccessfulPayment;
use App\Jobs\VerifyPayoutStatus;
use App\Models\AdminUser;
use App\Models\PaymentOrder;
use App\Services\Admin\AuditService;
use App\Services\Collections\CollectionService;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Risk\ApprovalService;
use App\Services\Risk\FraudRiskService;
use App\Services\Settlements\PayoutService;
use App\Services\Settlements\ReconciliationService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly ReconciliationService $reconciliation,
        private readonly PaymentProviderManager $providers,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $query = PaymentOrder::query()->with(['beneficiary', 'settlement']);

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('public_reference', 'like', '%'.$search.'%')
                    ->orWhere('creator_name', 'like', '%'.$search.'%')
                    ->orWhere('provider_reference', 'like', '%'.$search.'%');

                if (filter_var($search, FILTER_VALIDATE_EMAIL)) {
                    $builder->orWhere('creator_email_hash', hash('sha256', mb_strtolower($search)));
                }

                $builder->orWhereHas('collections', function ($collection) use ($search): void {
                    $collection->where('provider_transaction_id', $search)
                        ->orWhere('transaction_reference', $search)
                        ->orWhere('provider_reference', $search);
                })->orWhereHas('virtualAccounts', fn ($account) => $account->where('provider_reference', $search))
                    ->orWhereHas('providerTransactions', function ($transaction) use ($search): void {
                        $transaction->where('provider_transaction_id', $search)->orWhere('provider_reference', $search);
                    });
            });
        }

        foreach (['collection_currency' => 'currency', 'status' => 'status'] as $field => $param) {
            if ($value = $request->query($param)) {
                $query->where($field, $value);
            }
        }

        if ($settlementStatus = $request->query('settlement_status')) {
            $query->whereHas('settlement', fn ($builder) => $builder->where('status', $settlementStatus));
        }

        if ($request->boolean('review')) {
            $query->where('requires_review', true);
        }

        if ($request->has('archived')) {
            if ($request->boolean('archived')) {
                $query->whereNotNull('archived_at');
            } else {
                $query->whereNull('archived_at');
            }
        }

        if ($from = $request->query('from')) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        return view('admin.orders.index', [
            'orders' => $query->latest()->paginate(20)->withQueryString(),
            'statuses' => OrderStatus::cases(),
        ]);
    }

    public function show(PaymentOrder $order): View
    {
        $order->load([
            'beneficiary.kycRecords', 'virtualAccount', 'collections', 'attempts',
            'settlement.payouts', 'commission', 'quotes', 'conversions',
            'refunds', 'events', 'providerTransactions',
        ]);

        $this->audit->log('order.viewed', 'Viewed payment order '.$order->public_reference.'.', $order);

        return view('admin.orders.show', ['order' => $order]);
    }

    public function verifyProvider(PaymentOrder $order): RedirectResponse
    {
        try {
            $lookup = $this->reconciliation->providerLookup($order);
        } catch (\Throwable $exception) {
            return back()->withErrors(['provider' => 'Provider lookup failed: '.$exception->getMessage()]);
        }

        $this->audit->log('order.provider_verified', 'Queried provider status for '.$order->public_reference.'.', $order, $lookup);

        return back()->with('provider_lookup', $lookup);
    }

    public function resolve(
        ResolveOrderRequest $request,
        PaymentOrder $order,
        CollectionService $collections,
    ): RedirectResponse {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $decision = (string) $request->validated('decision');
        $note = (string) $request->validated('note');

        if ($decision === 'hold') {
            $this->reconciliation->hold($order, $admin, $note);
            $this->audit->log('order.review_held', 'Held order '.$order->public_reference.' for review.', $order, ['note' => $note]);

            return back()->with('success', 'Order remains under review and has been logged.');
        }

        if ($decision === 'refund') {
            $amount = $request->validated('refund_amount')
                ? Money::fromDecimal((string) $request->validated('refund_amount'), $order->collection_currency)
                : $order->refundableMoney();

            app(FraudRiskService::class)->assessRefund($order, $amount->minor);

            if (app(ApprovalService::class)->requiresApproval($amount->minor)) {
                $approval = app(ApprovalService::class)->request('refund', $order, [
                    'order_id' => $order->id,
                    'amount_minor' => $amount->minor,
                    'currency' => $amount->currency->value,
                    'reason' => $note,
                ], $admin);

                $this->audit->log('order.refund_approval_requested', 'Refund for '.$order->public_reference.' requires a second administrator.', $order, [
                    'amount' => $amount->toDecimal(), 'approval_id' => $approval->id,
                ]);

                return back()->with('success', 'Refund recorded for dual approval. A different administrator must approve it.');
            }

            $refund = $this->reconciliation->refund($order, $admin, $amount, $note);
            $this->audit->log('order.refunded', 'Requested refund for '.$order->public_reference.'.', $order, [
                'amount' => $amount->toDecimal(), 'refund_id' => $refund->id,
            ]);

            return back()->with('success', 'Refund request recorded. Provider status: '.$refund->status.'.');
        }

        $lookup = $this->reconciliation->providerLookup($order);

        if (($lookup['status'] ?? null) !== 'successful') {
            throw ValidationException::withMessages([
                'decision' => 'The provider does not confirm a successful collection. This order cannot be accepted.',
            ]);
        }

        $currency = Currency::tryFrom((string) ($lookup['currency'] ?? ''));

        if ($currency === null || $currency !== $order->collection_currency) {
            throw ValidationException::withMessages(['decision' => 'Verified payment currency does not match the order.']);
        }

        $received = Money::fromMinor((int) ($lookup['amount_minor'] ?? 0), $currency);

        $accepted = $collections->acceptVerifiedException(
            $order,
            $received,
            isset($lookup['transaction_id']) ? (string) $lookup['transaction_id'] : null,
            (string) $lookup['provider'],
            $admin,
            $note,
            $request->boolean('allow_partial'),
        );

        ProcessSuccessfulPayment::dispatch($accepted->id)->onQueue('settlements');

        $this->audit->log('order.exception_accepted', 'Accepted verified provider payment for '.$order->public_reference.'.', $order, [
            'amount' => $received->toDecimal(),
            'transaction_id' => $lookup['transaction_id'] ?? null,
            'note' => $note,
        ]);

        return back()->with('success', 'Verified payment accepted. Settlement pipeline dispatched.');
    }

    public function retryPayout(PaymentOrder $order, PayoutService $payouts): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();
        $payout = $order->settlement?->payouts()->latest('id')->first();

        if ($payout === null) {
            return back()->withErrors(['payout' => 'No payout exists for this order.']);
        }

        if (app(ApprovalService::class)->requiresApproval((int) $payout->amount_minor)) {
            $approval = app(ApprovalService::class)->request('payout_retry', $payout, [
                'payout_id' => $payout->id,
            ], $admin);

            $this->audit->log('payout.retry_approval_requested', 'Payout retry requires a second administrator.', $order, [
                'payout_id' => $payout->id, 'approval_id' => $approval->id,
            ]);

            return back()->with('success', 'Payout retry recorded for dual approval. A different administrator must approve it.');
        }

        try {
            $new = $payouts->retryManually($payout, $admin->id);
        } catch (\Throwable $exception) {
            return back()->withErrors(['payout' => $exception->getMessage()]);
        }

        VerifyPayoutStatus::dispatch($new->id, 1)->delay(now()->addSeconds(30))->onQueue('payouts');

        $this->audit->log('payout.retry', 'Retried payout after verifying prior failure.', $order, [
            'payout_id' => $new->id, 'reference' => $new->client_reference,
        ]);

        return back()->with('success', 'Payout retry created after provider verification.');
    }
}
