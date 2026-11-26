@extends('layouts.admin')

@section('title', 'Commission rules')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Commission rules</h1><p class="mt-1 text-xs text-slate-500">Rules are snapshotted into orders. Editing a rule never changes an existing order.</p></div>
    @if(auth('admin')->user()?->canManageSettings())
        <a href="{{ route('admin.commissions.create') }}" class="btn btn-primary btn-sm">New rule</a>
    @endif
</div>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Rule</th><th>Pair</th><th>Type</th><th>Rate</th><th>Fixed</th><th>Min / max</th><th>Provider fee</th><th>Priority</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($rules as $rule)
                    <tr>
                        <td class="font-bold text-brand-950">{{ $rule->name }}</td>
                        <td class="text-xs">{{ $rule->collection_currency?->value ?? 'Any' }} → {{ $rule->settlement_currency->value }}</td>
                        <td class="text-xs capitalize">{{ str_replace('_', ' ', $rule->type->value) }}</td>
                        <td class="font-bold">{{ rtrim(rtrim(number_format($rule->percentage_basis_points / 100, 2, '.', ''), '0'), '.') }}%</td>
                        <td>{{ \App\Support\Money::fromMinor($rule->fixed_amount_minor, $rule->settlement_currency)->format() }}</td>
                        <td class="text-xs text-slate-500">{{ \App\Support\Money::fromMinor($rule->min_commission_minor, $rule->settlement_currency)->format() }}@if($rule->max_commission_minor !== null) / {{ \App\Support\Money::fromMinor($rule->max_commission_minor, $rule->settlement_currency)->format() }}@endif</td>
                        <td>{{ rtrim(rtrim(number_format($rule->provider_fee_basis_points / 100, 2, '.', ''), '0'), '.') }}%</td>
                        <td>{{ $rule->priority }}</td>
                        <td><x-badge :tone="$rule->active ? 'green' : 'slate'" :label="$rule->active ? 'Active' : 'Inactive'" /></td>
                        <td>
                            @if(auth('admin')->user()?->canManageSettings())
                                <div class="flex gap-1.5">
                                    <a href="{{ route('admin.commissions.edit', $rule) }}" class="btn btn-secondary btn-sm">Edit</a>
                                    <form method="POST" action="{{ route('admin.commissions.toggle', $rule) }}">@csrf<button class="btn btn-secondary btn-sm" type="submit">{{ $rule->active ? 'Disable' : 'Enable' }}</button></form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="py-8 text-center text-xs text-slate-500">No commission rules. Create one before accepting production orders.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
