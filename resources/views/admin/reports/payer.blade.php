@extends('layouts.admin')

@section('title', 'Payer reports')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Payer reports</h1>
        <p class="mt-1 text-xs text-slate-500">Problems reported from a payment page. {{ number_format($openCount) }} open.</p>
    </div>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.payment-reports.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <select class="input max-w-[12rem]" name="status">
            <option value="open" @selected($status === 'open')>Open</option>
            <option value="resolved" @selected($status === 'resolved')>Resolved</option>
            <option value="" @selected($status === '')>All</option>
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Reported</th><th>Order</th><th>Reason</th><th>Details</th><th>Reporter</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($reports as $report)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $report->created_at?->format('j M Y, g:ia') }}</td>
                        <td class="font-mono text-[0.65rem] font-bold text-brand-950">{{ $report->order?->public_reference ?? '—' }}</td>
                        <td class="text-xs font-bold">{{ \App\Models\PaymentReport::REASONS[$report->reason] ?? $report->reason }}</td>
                        <td class="max-w-md text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($report->message, 180) }}</td>
                        <td class="text-xs text-slate-500">{{ $report->reporter_email ?? '—' }}</td>
                        <td><span class="badge {{ $report->status === 'resolved' ? 'badge-green' : 'badge-amber' }}">{{ ucfirst($report->status) }}</span></td>
                        <td>
                            <div class="flex justify-end gap-1.5">
                                @if($report->order)
                                    <a href="{{ route('admin.orders.show', $report->order) }}" class="btn btn-secondary btn-sm">Order</a>
                                @endif
                                @if($report->status !== 'resolved')
                                    <form method="POST" action="{{ route('admin.payment-reports.resolve', $report) }}">
                                        @csrf
                                        <button class="btn btn-secondary btn-sm" type="submit">Resolve only</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="7" class="bg-canvas">
                            @if($report->status === 'resolved')
                                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Reply</p>
                                <p class="mt-1 whitespace-pre-line text-xs text-slate-700">{{ $report->admin_reply ?? 'Resolved without a reply.' }}</p>
                            @else
                                <form method="POST" action="{{ route('admin.payment-reports.reply', $report) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                                    @csrf
                                    <div class="flex-1">
                                        <label class="field-label" for="admin_reply_{{ $report->id }}">Reply to payer</label>
                                        <textarea class="input min-h-16" id="admin_reply_{{ $report->id }}" name="admin_reply" maxlength="2000" required placeholder="Explain the outcome and next step."></textarea>
                                    </div>
                                    <button class="btn btn-primary btn-sm" type="submit">Reply &amp; resolve</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No payer reports.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-line p-4">{{ $reports->links() }}</div>
</div>
@endsection
