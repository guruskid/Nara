<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CommissionRuleRequest;
use App\Models\CommissionRule;
use App\Services\Admin\AuditService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CommissionController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.commissions.index', [
            'rules' => CommissionRule::query()->orderByDesc('priority')->orderBy('settlement_currency')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.commissions.form', ['rule' => new CommissionRule(['active' => true, 'type' => 'percentage'])]);
    }

    public function store(CommissionRuleRequest $request): RedirectResponse
    {
        $rule = CommissionRule::create($this->attributes($request));
        $this->audit->log('commission.created', 'Created commission rule '.$rule->name.'.', $rule, $rule->toArray());

        return redirect()->route('admin.commissions.index')->with('success', 'Commission rule created. It applies only to new orders.');
    }

    public function edit(CommissionRule $commission): View
    {
        return view('admin.commissions.form', ['rule' => $commission]);
    }

    public function update(CommissionRuleRequest $request, CommissionRule $commission): RedirectResponse
    {
        $before = $commission->toArray();
        $commission->update($this->attributes($request));
        $this->audit->log('commission.updated', 'Updated commission rule '.$commission->name.'.', $commission, [
            'before' => $before, 'after' => $commission->fresh()->toArray(),
        ]);

        return redirect()->route('admin.commissions.index')->with('success', 'Commission rule updated. Existing orders retain their stored pricing.');
    }

    public function toggle(CommissionRule $commission): RedirectResponse
    {
        $commission->update(['active' => ! $commission->active]);
        $this->audit->log('commission.toggled', ($commission->active ? 'Enabled' : 'Disabled').' commission rule '.$commission->name.'.', $commission);

        return back()->with('success', 'Commission rule status updated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(CommissionRuleRequest $request): array
    {
        $currency = Currency::from($request->validated('settlement_currency'));

        return [
            'name' => $request->validated('name'),
            'collection_currency' => $request->validated('collection_currency') ?: null,
            'settlement_currency' => $currency->value,
            'transaction_type' => 'collection',
            'type' => $request->validated('type'),
            'percentage_basis_points' => (int) round(((float) $request->validated('percentage')) * 100),
            'fixed_amount_minor' => $this->minor($request->validated('fixed_amount'), $currency),
            'min_commission_minor' => $this->minor($request->validated('minimum_commission'), $currency),
            'max_commission_minor' => $request->filled('maximum_commission')
                ? $this->minor($request->validated('maximum_commission'), $currency)
                : null,
            'provider_fee_basis_points' => (int) round(((float) $request->validated('provider_fee_percentage')) * 100),
            'priority' => (int) $request->validated('priority'),
            'active' => $request->boolean('active'),
        ];
    }

    private function minor(?string $decimal, Currency $currency): int
    {
        return blank($decimal) ? 0 : Money::fromDecimal($decimal, $currency)->minor;
    }
}
