@extends('layouts.admin')

@section('title', 'Disposable email domains')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Disposable email domains</h1>
        <p class="mt-1 text-xs text-slate-500">Block temporary email providers without a deployment. Changes apply to new order validation immediately.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-3 sm:grid-cols-2">
    @foreach([
        ['Active blocked domains', $stats['active']],
        ['Total domains', $stats['total']],
    ] as [$label, $value])
        <div class="card p-4">
            <p class="text-[0.65rem] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-950">{{ number_format($value) }}</p>
        </div>
    @endforeach
</div>

@if(auth('admin')->user()?->canManageRisk())
<form method="POST" action="{{ route('admin.risk.disposable-emails.store') }}" class="card mt-4 p-5">
    @csrf
    <h2 class="text-sm font-extrabold text-brand-950">Block a domain</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
        <div>
            <label class="field-label" for="domain">Domain</label>
            <input class="input" id="domain" name="domain" value="{{ old('domain') }}" placeholder="temp-mail.org" required maxlength="190">
            @error('domain')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="notes">Notes <span class="font-normal text-slate-400">(optional)</span></label>
            <input class="input" id="notes" name="notes" value="{{ old('notes') }}" maxlength="500">
        </div>
        <div class="flex items-end">
            <button class="btn btn-primary" type="submit">Block domain</button>
        </div>
    </div>
</form>
@endif

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Domain</th><th>Source</th><th>Notes</th><th>Status</th><th>Added by</th><th></th></tr></thead>
            <tbody>
                @forelse($domains as $domain)
                    <tr>
                        <td class="font-mono text-xs font-bold">{{ $domain->domain }}</td>
                        <td><span class="badge badge-slate">{{ $domain->source }}</span></td>
                        <td class="max-w-md text-xs text-slate-600">{{ $domain->notes ?? '—' }}</td>
                        <td><span class="badge {{ $domain->active ? 'badge-red' : 'badge-slate' }}">{{ $domain->active ? 'Blocked' : 'Inactive' }}</span></td>
                        <td class="text-xs text-slate-500">{{ $domain->createdBy?->email ?? 'System' }}</td>
                        <td>
                            @if(auth('admin')->user()?->canManageRisk())
                                <form method="POST" action="{{ route('admin.risk.disposable-emails.toggle', $domain) }}">
                                    @csrf
                                    <button class="btn btn-secondary btn-sm" type="submit">{{ $domain->active ? 'Unblock' : 'Block' }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No disposable domains yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $domains->links() }}</div>
</div>
@endsection
