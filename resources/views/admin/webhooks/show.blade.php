@extends('layouts.admin')

@section('title', 'Webhook #'.$webhook->id)

@section('content')
<a href="{{ route('admin.webhooks.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Webhook logs</a>
<div class="mt-1 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-lg font-extrabold text-brand-950">Webhook #{{ $webhook->id }} · {{ $webhook->provider }}</h1>
    <x-badge :tone="$webhook->signature_valid ? 'green' : 'red'" :label="$webhook->signature_valid ? 'Signature valid' : 'Invalid signature'" />
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-[0.8fr_1.2fr]">
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Metadata</h2>
        <dl class="mt-3 space-y-3 text-xs">
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Event type</dt><dd class="font-bold">{{ $webhook->event_type ?? '—' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Event ID</dt><dd class="break-all font-mono font-bold">{{ $webhook->event_id ?? '—' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Idempotency key</dt><dd class="break-all font-mono text-[0.65rem]">{{ $webhook->idempotency_key }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Status</dt><dd class="font-bold">{{ $webhook->status }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Attempts</dt><dd class="font-bold">{{ $webhook->attempts }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Processed</dt><dd class="font-bold">{{ $webhook->processed_at?->toDayDateTimeString() ?? '—' }}</dd></div>
        </dl>

        @if($webhook->signature_valid && auth('admin')->user()?->canManageMoney())
            <form method="POST" action="{{ route('admin.webhooks.replay', $webhook) }}" class="mt-4" onsubmit="return confirm('Replay this webhook? Idempotency guards will prevent duplicate financial operations.');">
                @csrf
                <button class="btn btn-secondary btn-sm" type="submit">Replay event</button>
            </form>
        @endif

        <h2 class="mt-5 text-sm font-extrabold text-brand-950">Headers</h2>
        <pre class="mt-2 max-h-48 overflow-auto rounded-lg bg-slate-950 p-3 text-[0.62rem] leading-relaxed text-slate-200">{{ json_encode($webhook->headers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
    </div>

    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Payload</h2>
        @if($webhook->failure_reason)
            <p class="mt-2 rounded-lg bg-red-50 p-2 text-xs text-red-700">{{ $webhook->failure_reason }}</p>
        @endif
        <pre class="mt-3 max-h-[36rem] overflow-auto rounded-lg bg-slate-950 p-3 text-[0.62rem] leading-relaxed text-slate-200">{{ json_encode($webhook->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
    </div>
</div>
@endsection
