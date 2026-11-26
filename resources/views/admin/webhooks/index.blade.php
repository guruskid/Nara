@extends('layouts.admin')

@section('title', 'Webhook logs')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Webhook logs</h1><p class="mt-1 text-xs text-slate-500">Raw provider events, signature outcome and processing status.</p></div>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-5">
        <div><label class="field-label" for="provider">Provider</label><input class="input" id="provider" name="provider" value="{{ request('provider') }}"></div>
        <div><label class="field-label" for="status">Status</label><select class="input" id="status" name="status"><option value="">All</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
        <div><label class="field-label" for="event_type">Event type</label><input class="input" id="event_type" name="event_type" value="{{ request('event_type') }}"></div>
        <div class="sm:col-span-2 flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.webhooks.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>ID</th><th>Provider</th><th>Event</th><th>Signature</th><th>Status</th><th>Received</th></tr></thead>
            <tbody>
                @forelse($events as $event)
                    <tr>
                        <td><a href="{{ route('admin.webhooks.show', $event) }}" class="font-mono text-[0.68rem] font-bold text-brand-900 hover:underline">#{{ $event->id }}</a></td>
                        <td class="text-xs font-bold">{{ $event->provider }}</td>
                        <td class="text-xs">{{ $event->event_type ?? '—' }}<p class="font-mono text-[0.62rem] text-slate-500">{{ $event->event_id }}</p></td>
                        <td><x-badge :tone="$event->signature_valid ? 'green' : 'red'" :label="$event->signature_valid ? 'Valid' : 'Invalid'" /></td>
                        <td><x-badge :tone="match($event->status) { 'processed' => 'green', 'failed','invalid_signature' => 'red', 'duplicate' => 'slate', default => 'amber' }" :label="ucfirst(str_replace('_', ' ', $event->status))" />@if($event->failure_reason)<p class="mt-1 max-w-xs text-[0.62rem] text-red-700">{{ $event->failure_reason }}</p>@endif</td>
                        <td class="text-xs text-slate-500">{{ $event->created_at->format('j M Y g:ia') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No webhook events.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $events->links() }}</div>
@endsection
