@extends('layouts.admin')

@section('title', 'Payment recovery queue')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Payment recovery</h1>
        <p class="mt-1 text-xs text-slate-500">Unmatched, late, duplicate or otherwise unsolicited provider collections that need investigation.</p>
    </div>
    <div class="flex gap-2"><a href="{{ route('admin.recoveries.export', request()->query()) }}" class="btn btn-secondary btn-sm">Export CSV</a><a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a></div>
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-3 sm:grid-cols-3">
    @foreach([
        ['Unmatched', $stats['unmatched']],
        ['Investigating', $stats['investigating']],
        ['Resolved / refunded / ignored', $stats['resolved']],
    ] as [$label, $value])
        <div class="card p-4">
            <p class="text-[0.65rem] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-950">{{ number_format($value) }}</p>
        </div>
    @endforeach
</div>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.recoveries.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <input class="input max-w-xs" name="q" value="{{ $search }}" placeholder="Provider transaction, reference or order">
        <select class="input max-w-[12rem]" name="status">
            @foreach(['' => 'All statuses', 'unmatched' => 'Unmatched', 'investigating' => 'Investigating', 'resolved' => 'Resolved', 'refunded' => 'Refunded', 'ignored' => 'Ignored'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Received</th><th>Provider txn</th><th>Order ref</th><th>Amount</th><th>Status</th><th>Assigned</th><th>Notes</th><th></th></tr></thead>
            <tbody>
                @forelse($recoveries as $recovery)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $recovery->created_at?->format('j M g:ia') }}</td>
                        <td class="max-w-[12rem] break-all font-mono text-[0.62rem]">{{ $recovery->provider }} · {{ $recovery->provider_transaction_id }}</td>
                        <td class="font-mono text-[0.62rem]">{{ $recovery->order_reference ?? '—' }}@if($recovery->order)<br><a href="{{ route('admin.orders.show', $recovery->order) }}" class="font-bold text-brand-900 underline">Open order</a>@endif</td>
                        <td class="text-xs font-bold">{{ $recovery->amount_minor > 0 ? \App\Support\Money::fromMinor($recovery->amount_minor, $recovery->currency ?? \App\Enums\Currency::NGN)->format() : '—' }}</td>
                        <td><span class="badge {{ $recovery->status === 'unmatched' ? 'badge-red' : ($recovery->status === 'investigating' ? 'badge-amber' : 'badge-green') }}">{{ $recovery->status }}</span></td>
                        <td class="text-xs">{{ $recovery->assignedTo?->email ?? '—' }}</td>
                        <td class="max-w-xs text-xs text-slate-600">{{ $recovery->notes ?? $recovery->reason }}@if($recovery->status === 'unmatched' || $recovery->status === 'investigating')<br><span class="font-semibold {{ $recovery->sla_due_at?->isPast() ? 'text-red-700' : 'text-slate-400' }}">SLA {{ $recovery->sla_due_at?->isPast() ? 'breached' : 'due '.$recovery->sla_due_at?->diffForHumans() }}</span>@endif</td>
                        <td>
                            @if(auth('admin')->user()?->canManageMoney())
                                <form method="POST" action="{{ route('admin.recoveries.update', $recovery) }}" class="flex flex-col gap-1.5">
                                    @csrf
                                    @method('PUT')
                                    <select class="input h-8 w-40 text-xs" name="status">
                                        @foreach(['unmatched','investigating','resolved','refunded','ignored'] as $option)
                                            <option value="{{ $option }}" @selected($recovery->status === $option)>{{ ucfirst($option) }}</option>
                                        @endforeach
                                    </select>
                                    <select class="input h-8 w-44 text-xs" name="assigned_to_admin_id" aria-label="Assign recovery"><option value="">Unassigned</option>@foreach($admins as $admin)<option value="{{ $admin->id }}" @selected($recovery->assigned_to_admin_id === $admin->id)>{{ $admin->name }} · {{ $admin->role->value }}</option>@endforeach</select>
                                    <input class="input h-8 w-40 text-xs" name="notes" value="{{ $recovery->notes }}" placeholder="Investigation note">
                                    <button class="btn btn-secondary btn-sm" type="submit">Update</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-xs text-slate-500">No recovery records.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $recoveries->links() }}</div>
</div>
@endsection
