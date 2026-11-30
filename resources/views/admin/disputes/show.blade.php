@extends('layouts.admin')

@section('title', 'Dispute #'.$dispute->id)

@section('content')
<a href="{{ route('admin.disputes.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Disputes</a>
<div class="mt-1 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Dispute #{{ $dispute->id }}</h1>
        <p class="mt-1 text-xs text-slate-500">{{ $dispute->reason }} · {{ $dispute->order?->public_reference }}</p>
    </div>
    <span class="badge {{ $dispute->isOpen() ? 'badge-amber' : 'badge-green' }}">{{ ucfirst(str_replace('_', ' ', $dispute->status)) }}</span>
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <div class="card p-5 lg:col-span-2">
        <h2 class="text-sm font-extrabold text-brand-950">Dispute details</h2>
        <dl class="mt-3 grid gap-2 text-xs sm:grid-cols-2">
            <div><dt class="text-slate-500">Order</dt><dd class="font-bold">{{ $dispute->order?->public_reference }}</dd></div>
            <div><dt class="text-slate-500">Beneficiary</dt><dd class="font-bold">{{ $dispute->order?->beneficiary?->full_name ?? $dispute->order?->beneficiary?->account_name }}</dd></div>
            <div><dt class="text-slate-500">Amount</dt><dd class="font-bold">{{ \App\Support\Money::fromMinor($dispute->amount_minor, $dispute->currency)->format() }}</dd></div>
            <div><dt class="text-slate-500">Provider reference</dt><dd class="font-mono font-bold">{{ $dispute->provider_reference ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Due</dt><dd class="font-bold">{{ $dispute->due_at?->format('j M Y') ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Resolved</dt><dd class="font-bold">{{ $dispute->resolved_at?->format('j M Y, g:ia') ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">Description</dt><dd class="mt-1 whitespace-pre-line text-slate-700">{{ $dispute->description ?? '—' }}</dd></div>
        </dl>

        <form method="POST" action="{{ route('admin.disputes.status', $dispute) }}" class="mt-5 grid gap-2 sm:grid-cols-[12rem_1fr_auto]">
            @csrf
            <select class="input" name="status">
                @foreach(\App\Models\Dispute::STATUSES as $option)
                    <option value="{{ $option }}" @selected($dispute->status === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                @endforeach
            </select>
            <input class="input" name="resolution_notes" value="{{ $dispute->resolution_notes }}" placeholder="Resolution notes">
            <button class="btn btn-primary btn-sm" type="submit">Update</button>
        </form>
    </div>

    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Evidence</h2>
        <form method="POST" action="{{ route('admin.disputes.evidence.store', $dispute) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
            @csrf
            <input class="input" name="evidence" type="file" accept=".pdf,.jpg,.jpeg,.png,.txt,.csv" required>
            @error('evidence')<p class="error">{{ $message }}</p>@enderror
            <button class="btn btn-secondary btn-sm" type="submit">Upload evidence</button>
        </form>
        <div class="mt-4 space-y-2">
            @forelse($dispute->evidence as $item)
                <div class="flex items-center justify-between gap-2 rounded-lg border border-line p-2 text-[0.65rem]">
                    <span class="truncate">{{ $item->original_name }}</span>
                    <a href="{{ route('admin.disputes.evidence.download', [$dispute, $item]) }}" class="btn btn-secondary btn-sm">Download</a>
                </div>
            @empty
                <p class="text-xs text-slate-500">No evidence uploaded.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
