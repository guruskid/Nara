@extends('layouts.admin')

@section('title', 'SAR / STR filings')

@php
    // Keep the form open after a failed submit so the person sees their input and the errors.
    $formOpen = $errors->any() || filled(old('narrative')) || filled(old('amount'));
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">SAR / STR filings</h1>
        <p class="mt-1 text-sm text-slate-500">Prepare, submit and track suspicious activity or transaction reports.</p>
    </div>
    <button type="button" id="open-filing-btn" class="btn btn-primary btn-sm"
            aria-expanded="{{ $formOpen ? 'true' : 'false' }}" aria-controls="filing-form-panel">
        Create filing
    </button>
</div>

@include('partials.flashes')

@if($errors->any())
    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
        <p class="font-bold">The filing was not saved. Fix the following and try again:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Filing form: hidden until "Create filing" is clicked --}}
<form id="filing-form-panel" method="POST" action="{{ route('admin.filings.store') }}"
      class="card mt-4 p-5 {{ $formOpen ? '' : 'hidden' }}">
    @csrf
    <h2 class="text-sm font-extrabold text-brand-950">New filing</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="field-label" for="compliance_case_id">Compliance case</label>
            <select class="input" id="compliance_case_id" name="compliance_case_id">
                <option value="">No linked case</option>
                @foreach($cases as $case)
                    <option value="{{ $case->id }}" @selected((string) old('compliance_case_id') === (string) $case->id)>{{ $case->case_number }} · {{ \Illuminate\Support\Str::limit($case->summary, 50) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="filing_type">Type</label>
            <select class="input" id="filing_type" name="filing_type">
                <option value="str" @selected(old('filing_type') === 'str')>STR</option>
                <option value="sar" @selected(old('filing_type') === 'sar')>SAR</option>
            </select>
        </div>
        <div>
            <label class="field-label" for="amount">Amount <span class="font-normal text-slate-500">(optional)</span></label>
            <input class="input" id="amount" name="amount" inputmode="decimal" value="{{ old('amount') }}" placeholder="0.00">
        </div>
        <div>
            <label class="field-label" for="due_at">Due</label>
            <input class="input" id="due_at" name="due_at" type="date" value="{{ old('due_at') }}">
        </div>
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label" for="narrative">Suspicion narrative</label>
            <textarea class="input min-h-28" id="narrative" name="narrative" required maxlength="20000">{{ old('narrative') }}</textarea>
        </div>
    </div>
    <div class="mt-4 flex items-center gap-2">
        <button class="btn btn-primary" type="submit">Save draft</button>
        <button class="btn btn-secondary" type="button" id="cancel-filing-btn">Cancel</button>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.filings.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4" role="search" aria-label="Filter filings">
        <select class="input max-w-[12rem]" name="status" aria-label="Filing status">
            <option value="">All statuses</option>
            @foreach($statuses as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
            @endforeach
        </select>
        <select class="input max-w-[10rem]" name="type" aria-label="Filing type">
            <option value="">All types</option>
            <option value="str" @selected($type === 'str')>STR</option>
            <option value="sar" @selected($type === 'sar')>SAR</option>
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <caption class="sr-only">SAR and STR filings</caption>
            <thead>
                <tr>
                    <th scope="col">Created</th>
                    <th scope="col">Type</th>
                    <th scope="col">Case / subject</th>
                    <th scope="col" class="text-right">Amount</th>
                    <th scope="col">Status</th>
                    <th scope="col">Reference</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse($filings as $filing)
                    <tr>
                        <td class="whitespace-nowrap align-top text-xs text-slate-500">{{ $filing->created_at?->format('j M Y') }}</td>
                        <td class="align-top"><span class="badge badge-slate">{{ strtoupper($filing->filing_type) }}</span></td>
                        <td class="align-top text-xs">{{ $filing->case?->case_number ?? $filing->order?->public_reference ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right align-top text-sm font-bold tabular-nums">{{ $filing->amount_minor !== null && $filing->currency ? \App\Support\Money::fromMinor($filing->amount_minor, $filing->currency)->format() : '—' }}</td>
                        <td class="align-top"><span class="badge {{ in_array($filing->status, ['accepted'], true) ? 'badge-green' : (in_array($filing->status, ['rejected'], true) ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($filing->status) }}</span></td>
                        <td class="align-top font-mono text-xs">{{ $filing->reference ?? '—' }}</td>
                        <td class="align-top text-right"><a href="{{ route('admin.filings.show', $filing) }}" class="btn btn-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center">
                            <p class="text-sm font-semibold text-slate-700">No filings</p>
                            <p class="mt-1 text-xs text-slate-500">Use “Create filing” above to start a draft.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $filings->withQueryString()->links() }}</div>
</div>

<script>
    (function () {
        var openBtn = document.getElementById('open-filing-btn');
        var cancelBtn = document.getElementById('cancel-filing-btn');
        var panel = document.getElementById('filing-form-panel');
        if (!openBtn || !panel) return;

        function setOpen(open) {
            panel.classList.toggle('hidden', !open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                var first = document.getElementById('compliance_case_id');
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