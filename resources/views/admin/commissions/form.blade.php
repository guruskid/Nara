@extends('layouts.admin')

@section('title', $rule->exists ? 'Edit commission rule' : 'New commission rule')

@section('content')
<a href="{{ route('admin.commissions.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Commission rules</a>
<h1 class="mt-1 text-xl font-extrabold tracking-tight text-brand-950">{{ $rule->exists ? 'Edit commission rule' : 'New commission rule' }}</h1>

<form method="POST" action="{{ $rule->exists ? route('admin.commissions.update', $rule) : route('admin.commissions.store') }}" class="card mt-4 max-w-3xl p-5">
    @csrf
    @if($rule->exists) @method('PUT') @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label class="field-label" for="name">Rule name</label>
            <input class="input" id="name" name="name" value="{{ old('name', $rule->name) }}" required>
        </div>
        <div>
            <label class="field-label" for="collection_currency">Collection currency</label>
            <select class="input" id="collection_currency" name="collection_currency">
                <option value="">Any collection currency</option>
                @foreach(['NGN','USD','GBP','EUR'] as $currency)
                    <option value="{{ $currency }}" @selected(old('collection_currency', $rule->collection_currency?->value) === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="settlement_currency">Settlement currency</label>
            <select class="input" id="settlement_currency" name="settlement_currency" required>
                @foreach(['NGN','USD','GBP','EUR'] as $currency)
                    <option value="{{ $currency }}" @selected(old('settlement_currency', $rule->settlement_currency?->value ?? 'NGN') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="type">Commission type</label>
            <select class="input" id="type" name="type" required>
                @foreach(\App\Enums\CommissionType::cases() as $type)
                    <option value="{{ $type->value }}" @selected(old('type', $rule->type?->value ?? 'percentage') === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="percentage">Percentage (%)</label>
            <input class="input" id="percentage" name="percentage" inputmode="decimal" value="{{ old('percentage', $rule->exists ? rtrim(rtrim(number_format($rule->percentage_basis_points / 100, 2, '.', ''), '0'), '.') : '1') }}" required>
        </div>
        <div>
            <label class="field-label" for="fixed_amount">Fixed amount</label>
            <input class="input" id="fixed_amount" name="fixed_amount" inputmode="decimal" value="{{ old('fixed_amount', $rule->exists ? \App\Support\Money::fromMinor($rule->fixed_amount_minor, $rule->settlement_currency)->toDecimal() : '0.00') }}">
        </div>
        <div>
            <label class="field-label" for="provider_fee_percentage">Provider fee estimate (%)</label>
            <input class="input" id="provider_fee_percentage" name="provider_fee_percentage" inputmode="decimal" value="{{ old('provider_fee_percentage', $rule->exists ? rtrim(rtrim(number_format($rule->provider_fee_basis_points / 100, 2, '.', ''), '0'), '.') : '0') }}" required>
        </div>
        <div>
            <label class="field-label" for="minimum_commission">Minimum commission</label>
            <input class="input" id="minimum_commission" name="minimum_commission" inputmode="decimal" value="{{ old('minimum_commission', $rule->exists ? \App\Support\Money::fromMinor($rule->min_commission_minor, $rule->settlement_currency)->toDecimal() : '0.00') }}">
        </div>
        <div>
            <label class="field-label" for="maximum_commission">Maximum commission <span class="font-normal text-slate-400">(optional)</span></label>
            <input class="input" id="maximum_commission" name="maximum_commission" inputmode="decimal" value="{{ old('maximum_commission', $rule->max_commission_minor !== null ? \App\Support\Money::fromMinor($rule->max_commission_minor, $rule->settlement_currency)->toDecimal() : '') }}">
        </div>
        <div>
            <label class="field-label" for="priority">Priority</label>
            <input class="input" id="priority" name="priority" type="number" min="0" max="1000" value="{{ old('priority', $rule->priority ?? 10) }}" required>
        </div>
        <label class="flex items-center gap-2 pt-6 text-xs font-bold text-slate-700">
            <input type="checkbox" name="active" value="1" class="rounded border-line" @checked(old('active', $rule->active ?? true))>
            Active
        </label>
    </div>

    <div class="mt-5 flex gap-2">
        <button class="btn btn-primary" type="submit">{{ $rule->exists ? 'Save rule' : 'Create rule' }}</button>
        <a href="{{ route('admin.commissions.index') }}" class="btn btn-secondary">Cancel</a>
    </div>
</form>
@endsection
