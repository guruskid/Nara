@extends('layouts.admin')

@section('title', 'Filing '.$filing->id)

@section('content')
<a href="{{ route('admin.filings.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Filings</a>
<div class="mt-1 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">{{ strtoupper($filing->filing_type) }} filing #{{ $filing->id }}</h1>
        <p class="mt-1 text-xs text-slate-500">{{ $filing->case?->case_number ?? $filing->order?->public_reference }} · {{ $filing->status }}</p>
    </div>
    <span class="badge {{ in_array($filing->status, ['accepted'], true) ? 'badge-green' : (in_array($filing->status, ['rejected'], true) ? 'badge-red' : 'badge-amber') }}">{{ $filing->status }}</span>
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <div class="card p-5 lg:col-span-2">
        <h2 class="text-sm font-extrabold text-brand-950">Narrative</h2>
        <p class="mt-2 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ $filing->narrative }}</p>

        @if(in_array($filing->status, ['draft', 'ready'], true))
            <form method="POST" action="{{ route('admin.filings.update', $filing) }}" class="mt-4 space-y-2">
                @csrf
                @method('PUT')
                <textarea class="input min-h-32" name="narrative" required>{{ $filing->narrative }}</textarea>
                <select class="input max-w-[10rem]" name="status">
                    <option value="draft" @selected($filing->status === 'draft')>Draft</option>
                    <option value="ready" @selected($filing->status === 'ready')>Ready to submit</option>
                </select>
                <button class="btn btn-secondary btn-sm" type="submit">Save draft</button>
            </form>
        @endif

        @if(in_array($filing->status, ['draft', 'ready'], true))
            <form method="POST" action="{{ route('admin.filings.submit', $filing) }}" class="mt-4 flex flex-wrap gap-2">
                @csrf
                <input class="input max-w-xs" name="reference" placeholder="Filing / NFIU reference" required>
                <button class="btn btn-primary btn-sm" type="submit">Mark submitted</button>
            </form>
        @endif

        @if($filing->status === 'submitted')
            <form method="POST" action="{{ route('admin.filings.review', $filing) }}" class="mt-4 grid gap-2 sm:grid-cols-[10rem_1fr_auto]">
                @csrf
                <select class="input" name="status">
                    <option value="accepted">Accepted</option>
                    <option value="rejected">Rejected</option>
                </select>
                <input class="input" name="rejection_reason" placeholder="Rejection reason (if rejected)">
                <button class="btn btn-primary btn-sm" type="submit">Record outcome</button>
            </form>
        @endif
    </div>

    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Filing details</h2>
        <dl class="mt-3 space-y-2 text-xs">
            <div><dt class="text-slate-500">Type</dt><dd class="font-bold">{{ strtoupper($filing->filing_type) }}</dd></div>
            <div><dt class="text-slate-500">Reference</dt><dd class="font-bold">{{ $filing->reference ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Submitted</dt><dd class="font-bold">{{ $filing->submitted_at?->format('j M Y, g:ia') ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Due</dt><dd class="font-bold">{{ $filing->due_at?->format('j M Y') ?? '—' }}</dd></div>
            @if($filing->rejection_reason)
                <div><dt class="text-slate-500">Rejection reason</dt><dd class="font-bold text-red-700">{{ $filing->rejection_reason }}</dd></div>
            @endif
            @if($filing->subject_snapshot)
                <div><dt class="text-slate-500">Subject snapshot</dt><dd class="mt-1 break-words font-mono text-[0.6rem]">{{ json_encode($filing->subject_snapshot) }}</dd></div>
            @endif
        </dl>
    </div>
</div>
@endsection
