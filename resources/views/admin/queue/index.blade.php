@extends('layouts.admin')

@section('title', 'Queue monitor')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Queue monitor</h1>
        <p class="mt-1 text-xs text-slate-500">Pending jobs and failed jobs. Run a queue worker for the <code>default</code>, <code>notifications</code> and <code>webhooks</code> queues.</p>
    </div>
    @if($failedTotal > 0)
        <form method="POST" action="{{ route('admin.queue.retry-all') }}" onsubmit="return confirm('Retry all failed jobs?');">
            @csrf
            <button class="btn btn-primary btn-sm" type="submit">Retry all</button>
        </form>
    @endif
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-3 sm:grid-cols-3">
    <div class="stat-card">
        <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Pending jobs</p>
        <p class="mt-2 text-2xl font-extrabold text-brand-950">{{ number_format($pendingTotal) }}</p>
    </div>
    <div class="stat-card">
        <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Failed jobs</p>
        <p class="mt-2 text-2xl font-extrabold {{ $failedTotal > 0 ? 'text-red-700' : 'text-brand-950' }}">{{ number_format($failedTotal) }}</p>
    </div>
    <div class="stat-card">
        <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Queues in use</p>
        <p class="mt-2 text-2xl font-extrabold text-brand-950">{{ $queues->count() }}</p>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Pending by queue</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Queue</th><th>Pending</th><th>Oldest available</th></tr></thead>
            <tbody>
                @forelse($queues as $queue)
                    <tr>
                        <td class="font-mono text-xs font-bold">{{ $queue->queue }}</td>
                        <td>{{ number_format($queue->pending) }}</td>
                        <td class="text-xs text-slate-500">{{ $queue->oldest ? \Illuminate\Support\Carbon::createFromTimestamp($queue->oldest)->diffForHumans() : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-6 text-center text-xs text-slate-500">No pending jobs.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Failed jobs</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Failed</th><th>Queue</th><th>Exception</th><th></th></tr></thead>
            <tbody>
                @forelse($failed as $job)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ \Illuminate\Support\Carbon::parse($job->failed_at)->format('j M Y, g:ia') }}</td>
                        <td class="font-mono text-xs">{{ $job->queue }}</td>
                        <td class="max-w-xl break-words font-mono text-[0.65rem] text-red-700">{{ \Illuminate\Support\Str::limit($job->exception, 300) }}</td>
                        <td>
                            <div class="flex justify-end gap-1.5">
                                <form method="POST" action="{{ route('admin.queue.retry', $job->id) }}">
                                    @csrf
                                    <button class="btn btn-secondary btn-sm" type="submit">Retry</button>
                                </form>
                                <form method="POST" action="{{ route('admin.queue.forget', $job->id) }}" onsubmit="return confirm('Delete this failed job?');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-secondary btn-sm text-red-700" type="submit">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-8 text-center text-xs text-slate-500">No failed jobs.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $failed->links() }}</div>
</div>
@endsection
