@extends('layouts.admin')

@section('title', 'Admin activity logs')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Activity logs</h1><p class="mt-1 text-xs text-slate-500">Audit trail for administrative and sensitive actions.</p></div>
    <a href="{{ route('admin.activity.export', request()->query()) }}" class="btn btn-secondary btn-sm">Export CSV</a>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-5">
        <div class="sm:col-span-2"><label class="field-label" for="q">Description</label><input class="input" id="q" name="q" value="{{ request('q') }}"></div>
        <div><label class="field-label" for="action">Action</label><input class="input" id="action" name="action" value="{{ request('action') }}"></div>
        <div><label class="field-label" for="admin">Admin email</label><input class="input" id="admin" name="admin" value="{{ request('admin') }}"></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.activity.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Admin</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
            <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td class="text-[0.65rem] text-slate-500">{{ $log->created_at->format('j M Y g:ia') }}</td>
                        <td class="text-xs font-bold">{{ $log->admin?->name ?? 'System' }}<p class="text-[0.62rem] font-normal text-slate-500">{{ $log->admin?->email }}</p></td>
                        <td class="font-mono text-[0.62rem] text-brand-900">{{ $log->action }}</td>
                        <td class="max-w-md text-xs text-slate-600">{{ $log->description }}</td>
                        <td class="font-mono text-[0.62rem] text-slate-500">{{ $log->ip_address }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-xs text-slate-500">No activity recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
