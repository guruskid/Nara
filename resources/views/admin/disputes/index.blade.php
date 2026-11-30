@extends('layouts.admin')

@section('title', 'Disputes')

@php
    // Keep the form open after a failed submit so the person sees their input and the errors.
    $formOpen = $errors->any() || filled(old('payment_order_id')) || filled(old('reason'));
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Chargebacks &amp; disputes</h1>
        <p class="mt-1 text-sm text-slate-500">Record provider disputes, hold unsettled funds and keep the evidence trail.</p>
    </div>
    <button type="button" id="open-dispute-btn" class="btn btn-primary btn-sm"
            aria-expanded="{{ $formOpen ? 'true' : 'false' }}" aria-controls="dispute-form-panel">
        Open dispute
    </button>
</div>

@include('partials.flashes')

@if($errors->any())
    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
        <p class="font-bold">The dispute was not saved. Fix the following and try again:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Dispute form: hidden until "Open dispute" is clicked --}}
<form id="dispute-form-panel" method="POST" action="{{ route('admin.disputes.store') }}"
      class="card mt-4 p-5 {{ $formOpen ? '' : 'hidden' }}">
    @csrf
    <h2 class="text-sm font-extrabold text-brand-950">New dispute</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="field-label" for="payment_order_id">Order ID</label>
            <input class="input" id="payment_order_id" name="payment_order_id" type="number" min="1" required value="{{ old('payment_order_id') }}">
        </div>
        <div>
            <label class="field-label" for="amount">Amount</label>
            <input class="input" id="amount" name="amount" inputmode="decimal" required value="{{ old('amount') }}" placeholder="250.00">
        </div>
        <div>
            <label class="field-label" for="provider_reference">Provider reference</label>
            <input class="input" id="provider_reference" name="provider_reference" value="{{ old('provider_reference') }}">
        </div>
        <div>
            <label class="field-label" for="due_at">Respond by</label>
            <input class="input" id="due_at" name="due_at" type="date" value="{{ old('due_at') }}">
        </div>
        <div class="sm:col-span-2">
            <label class="field-label" for="reason">Reason</label>
            <input class="input" id="reason" name="reason" required maxlength="120" value="{{ old('reason') }}" placeholder="Fraud claim, service not received…">
        </div>
        <div class="sm:col-span-2">
            <label class="field-label" for="provider">Provider</label>
            <input class="input" id="provider" name="provider" value="{{ old('provider') }}" placeholder="Optional">
        </div>
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label" for="description">Description</label>
            <textarea class="input min-h-20" id="description" name="description" maxlength="5000">{{ old('description') }}</textarea>
        </div>
    </div>
    <div class="mt-4 flex items-center gap-2">
        <button class="btn btn-primary" type="submit">Save dispute</button>
        <button class="btn btn-secondary" type="button" id="cancel-dispute-btn">Cancel</button>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.disputes.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4" role="search" aria-label="Filter disputes">
        <input class="input max-w-xs" name="q" type="search" value="{{ $search }}" placeholder="Order or provider reference" aria-label="Search disputes">
        <select class="input max-w-[12rem]" name="status" aria-label="Dispute status">
            <option value="">All statuses</option>
            @foreach($statuses as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <caption class="sr-only">Chargebacks and disputes</caption>
            <thead>
                <tr>
                    <th scope="col">Opened</th>
                    <th scope="col">Order</th>
                    <th scope="col" class="text-right">Amount</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Status</th>
                    <th scope="col">Due</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse($disputes as $dispute)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $dispute->created_at?->format('j M Y, g:ia') }}</td>
                        <td class="font-mono text-xs font-bold">{{ $dispute->order?->public_reference ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right text-sm font-bold tabular-nums">{{ \App\Support\Money::fromMinor($dispute->amount_minor, $dispute->currency)->format() }}</td>
                        <td class="max-w-xs text-xs text-slate-600">{{ $dispute->reason }}</td>
                        <td><span class="badge {{ in_array($dispute->status, ['won','rejected'], true) ? 'badge-green' : (in_array($dispute->status, ['lost','accepted'], true) ? 'badge-red' : 'badge-amber') }}">{{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</span></td>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $dispute->due_at?->format('j M Y') ?? '—' }}</td>
                        <td class="text-right"><a href="{{ route('admin.disputes.show', $dispute) }}" class="btn btn-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center">
                            <p class="text-sm font-semibold text-slate-700">No disputes</p>
                            <p class="mt-1 text-xs text-slate-500">Use “Open dispute” above to record one.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $disputes->withQueryString()->links() }}</div>
</div>

<script>
    (function () {
        var openBtn = document.getElementById('open-dispute-btn');
        var cancelBtn = document.getElementById('cancel-dispute-btn');
        var panel = document.getElementById('dispute-form-panel');
        if (!openBtn || !panel) return;

        function setOpen(open) {
            panel.classList.toggle('hidden', !open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                var first = document.getElementById('payment_order_id');
                if (first) first.focus({ preventScroll: true });
            } else {
                openBtn.focus();
            }
        }

        openBtn.addEventListener('click', function () {
            setOpen(panel.classList.contains('hidden'));
        });
        if (cancelBtn) cancelBtn.addEventListener('click', function () { setOpen(false); });
        panel.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') setOpen(false);
        });
    })();
</script>
@endsection