@extends('layouts.admin')

@section('title', 'Developer webhooks')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Developer webhooks</h1>
        <p class="mt-1 text-xs text-slate-500">Outbound deliveries to developer endpoints. {{ number_format($failedCount) }} failed delivery(s).</p>
    </div>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.developer-webhooks.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <select class="input max-w-[12rem]" name="status">
            @foreach(['' => 'All statuses', 'delivered' => 'Delivered', 'failed' => 'Failed', 'pending' => 'Pending', 'delivering' => 'Delivering'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Developer</th><th>Endpoint</th><th>Event</th><th>Status</th><th>Attempts</th><th>Response</th><th></th></tr></thead>
            <tbody>
                @forelse($deliveries as $delivery)
                    <tr>
                        <td class="whitespace-nowrap text-[0.65rem] text-slate-500">{{ $delivery->created_at?->format('j M g:ia') }}</td>
                        <td class="text-[0.65rem] text-slate-600">{{ $delivery->endpoint?->apiClient?->user?->email ?? $delivery->endpoint?->apiClient?->name ?? '—' }}</td>
                        <td class="max-w-[16rem] truncate text-[0.65rem] text-slate-600">{{ $delivery->endpoint?->url ?? '—' }}</td>
                        <td><span class="badge badge-slate">{{ $delivery->event_type }}</span></td>
                        <td><span class="badge {{ $delivery->status === 'delivered' ? 'badge-green' : ($delivery->status === 'failed' ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($delivery->status) }}</span></td>
                        <td class="text-xs text-slate-500">{{ $delivery->attempts }}</td>
                        <td class="max-w-[14rem] truncate text-[0.65rem] text-slate-500">{{ $delivery->response_code ?? $delivery->error ?? '—' }}</td>
                        <td>
                            @if($delivery->status !== 'delivered')
                                <form method="POST" action="{{ route('admin.developer-webhooks.replay', $delivery) }}">
                                    @csrf
                                    <button class="btn btn-secondary btn-sm" type="submit">Replay</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-xs text-slate-500">No webhook deliveries.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-line p-4">{{ $deliveries->links() }}</div>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Configured endpoints</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Developer</th><th>URL</th><th>Events</th><th>Status</th><th>Failures</th><th>Last success</th></tr></thead>
            <tbody>
                @forelse($endpoints as $endpoint)
                    <tr>
                        <td class="text-[0.65rem]">{{ $endpoint->apiClient?->user?->email ?? $endpoint->apiClient?->name }}</td>
                        <td class="max-w-[20rem] break-all font-mono text-[0.65rem]">{{ $endpoint->url }}</td>
                        <td class="text-[0.65rem] text-slate-500">{{ count($endpoint->eventList()) }} event(s)</td>
                        <td><span class="badge {{ $endpoint->active ? 'badge-green' : 'badge-slate' }}">{{ $endpoint->active ? 'Active' : 'Inactive' }}</span></td>
                        <td>{{ $endpoint->failure_count }}</td>
                        <td class="text-xs text-slate-500">{{ $endpoint->last_success_at?->diffForHumans() ?? 'never' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-xs text-slate-500">No endpoints configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
