@extends('layouts.admin')

@section('title', 'Legal request '.$legalRequest->reference)

@section('content')
<a href="{{ route('admin.legal-requests.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Legal requests</a>
<div class="mt-1 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">{{ $legalRequest->reference }}</h1>
        <p class="mt-1 text-xs text-slate-500">{{ $legalRequest->agency }} · {{ $legalRequest->agency_case_number }} · {{ $legalRequest->request_type }}</p>
    </div>
    <a href="{{ route('admin.legal-requests.evidence', $legalRequest) }}" class="btn btn-primary btn-sm">Export evidence pack</a>
</div>

@include('partials.flashes')

@if(session('evidence_access_link'))
    <div class="mt-4 rounded-xl border border-brand-200 bg-brand-50 p-4">
        <p class="text-xs font-extrabold text-brand-950">Evidence access link created</p>
        <p class="mt-1 text-[0.68rem] text-brand-900/70">Copy this link now. It cannot be shown again.</p>
        <input class="input mt-2 font-mono text-xs" value="{{ session('evidence_access_link') }}" readonly onclick="this.select()">
    </div>
@endif

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <div class="card p-5 lg:col-span-2">
        <h2 class="text-sm font-extrabold text-brand-950">Request details</h2>
        <dl class="mt-3 grid gap-2 text-xs sm:grid-cols-2">
            <div><dt class="text-slate-500">Status</dt><dd class="font-bold">{{ $legalRequest->status }}</dd></div>
            <div><dt class="text-slate-500">Subject</dt><dd class="font-bold">{{ $legalRequest->order?->public_reference ?? $legalRequest->beneficiary?->full_name }}</dd></div>
            <div><dt class="text-slate-500">Received</dt><dd class="font-bold">{{ $legalRequest->received_at?->format('j M Y, g:ia') }}</dd></div>
            <div><dt class="text-slate-500">Due</dt><dd class="font-bold">{{ $legalRequest->due_at?->format('j M Y') ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Requester</dt><dd class="font-bold">{{ $legalRequest->requester_name }} {{ $legalRequest->requester_email }}</dd></div>
            <div><dt class="text-slate-500">Preservation started</dt><dd class="font-bold">{{ $legalRequest->preservation_started_at?->format('j M Y, g:ia') }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">Legal basis</dt><dd class="mt-1 whitespace-pre-line text-slate-700">{{ $legalRequest->legal_basis }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">Notes</dt><dd class="mt-1 whitespace-pre-line text-slate-700">{{ $legalRequest->notes ?? '—' }}</dd></div>
        </dl>

        <form method="POST" action="{{ route('admin.legal-requests.update', $legalRequest) }}" class="mt-5 grid gap-2 sm:grid-cols-[12rem_1fr_auto]">
            @csrf
            @method('PUT')
            <select class="input" name="status">
                @foreach(['received','verified','processing','responded','rejected','closed'] as $option)
                    <option value="{{ $option }}" @selected($legalRequest->status === $option)>{{ ucfirst($option) }}</option>
                @endforeach
            </select>
            <input class="input" name="notes" value="{{ $legalRequest->notes }}" placeholder="Update notes">
            <button class="btn btn-primary btn-sm" type="submit">Update</button>
        </form>
    </div>

    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Preservation holds</h2>
        <div class="mt-3 space-y-3">
            @forelse($legalRequest->holds as $hold)
                <div class="rounded-lg border border-line p-3 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold">{{ class_basename($hold->subject_type) }} #{{ $hold->subject_id }}</span>
                        <span class="badge {{ $hold->status === 'active' ? 'badge-amber' : 'badge-green' }}">{{ $hold->status }}</span>
                    </div>
                    <p class="mt-1 text-slate-600">{{ $hold->reason }}</p>
                    @if($hold->status === 'active' && auth('admin')->user()?->canManageSettings())
                        <form method="POST" action="{{ route('admin.legal-requests.holds.release', [$legalRequest, $hold]) }}" class="mt-2 flex gap-1.5">
                            @csrf
                            <input class="input h-8 flex-1 text-xs" name="reason" placeholder="Release reason" required>
                            <button class="btn btn-secondary btn-sm" type="submit">Release</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="text-xs text-slate-500">No holds.</p>
            @endforelse
        </div>

        <h2 class="mt-5 text-sm font-extrabold text-brand-950">Exports</h2>
        <div class="mt-2 space-y-1 text-[0.65rem] text-slate-500">
            @forelse($legalRequest->exports as $export)
                <p>{{ $export->created_at?->format('j M Y, g:ia') }} · {{ $export->format }} · {{ $export->file_hash }}</p>
            @empty
                <p>No exports yet.</p>
            @endforelse
        </div>
    </div>
</div>

<div class="card mt-4 p-5">
    <h2 class="text-sm font-extrabold text-brand-950">Law-enforcement evidence links</h2>
    <p class="mt-1 text-[0.68rem] text-slate-500">Create a time-limited link for a verified agency. Every access is logged and creates a new evidence export.</p>

    @if(auth('admin')->user()?->canManageRisk())
        <form method="POST" action="{{ route('admin.legal-requests.access-links.store', $legalRequest) }}" class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
            @csrf
            <input class="input" name="recipient_name" placeholder="Recipient name" required maxlength="190">
            <input class="input" name="recipient_agency" placeholder="Agency" maxlength="190">
            <input class="input" name="expires_hours" type="number" min="1" max="720" value="24" required>
            <input class="input" name="notes" placeholder="Notes" maxlength="1000">
            <button class="btn btn-primary btn-sm" type="submit">Create access link</button>
        </form>
    @endif

    <div class="mt-4 divide-y divide-line">
        @forelse($legalRequest->accessLinks as $link)
            <div class="py-3 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="font-bold text-brand-950">{{ $link->recipient_name }} @if($link->recipient_agency)· {{ $link->recipient_agency }}@endif</p>
                        <p class="mt-0.5 text-[0.62rem] text-slate-500">
                            Created {{ $link->created_at?->format('j M Y, g:ia') }} ·
                            Expires {{ $link->expires_at?->format('j M Y, g:ia') ?? 'never' }} ·
                            Accessed {{ $link->access_count }} time(s)
                            @if($link->last_accessed_at)· last {{ $link->last_accessed_at->format('j M Y, g:ia') }}@endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="badge {{ $link->revoked_at ? 'badge-red' : ($link->expires_at?->isPast() ? 'badge-slate' : 'badge-green') }}">{{ $link->revoked_at ? 'revoked' : ($link->expires_at?->isPast() ? 'expired' : 'active') }}</span>
                        @if(! $link->revoked_at && auth('admin')->user()?->canManageRisk())
                            <form method="POST" action="{{ route('admin.legal-requests.access-links.revoke', [$legalRequest, $link]) }}">
                                @csrf
                                <button class="btn btn-secondary btn-sm" type="submit">Revoke</button>
                            </form>
                        @endif
                    </div>
                </div>
                @if($link->notes)<p class="mt-1 text-[0.65rem] text-slate-600">{{ $link->notes }}</p>@endif
            </div>
        @empty
            <p class="py-4 text-xs text-slate-500">No evidence access links.</p>
        @endforelse
    </div>
</div>
@endsection
