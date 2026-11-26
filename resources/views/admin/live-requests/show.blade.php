@extends('layouts.admin')

@section('title', 'Live access application')

@section('content')
<a href="{{ route('admin.live-requests.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Live access requests</a>
<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold text-brand-950">{{ $liveRequest->legal_name }}</h1>
        <p class="mt-1 text-xs text-slate-500">{{ $liveRequest->user->name }} · {{ $liveRequest->user->email }}</p>
    </div>
    <span class="badge {{ $liveRequest->status === 'approved' ? 'badge-green' : ($liveRequest->status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($liveRequest->status) }}</span>
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-[1.2fr_0.8fr]">
    <div class="space-y-4">
        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Business</h2>
            <dl class="mt-3 grid gap-3 text-xs sm:grid-cols-2">
                <div><dt class="text-slate-500">Legal name</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->legal_name }}</dd></div>
                <div><dt class="text-slate-500">Type</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->business_type }}</dd></div>
                <div><dt class="text-slate-500">Country</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->country }}</dd></div>
                <div><dt class="text-slate-500">Website</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->website ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Registration number</dt><dd class="mt-0.5 font-mono font-bold">{{ $liveRequest->registration_number_encrypted ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Tax / TIN</dt><dd class="mt-0.5 font-mono font-bold">{{ $liveRequest->tax_id_encrypted ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Representative</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->representative_name }}</dd></div>
                <div><dt class="text-slate-500">Role / authority</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->representative_role ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Representative email</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->representative_email ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Phone</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->representative_phone_encrypted ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">ID type</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->representative_id_type ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">ID number</dt><dd class="mt-0.5 font-mono font-bold">{{ $liveRequest->representative_id_number_encrypted ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Monthly volume</dt><dd class="mt-0.5 font-bold">{{ $liveRequest->volumeMoney()?->format() ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Currencies</dt><dd class="mt-0.5 font-bold">{{ implode(', ', $liveRequest->currencies ?? []) }}</dd></div>
            </dl>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Use case</h2>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ $liveRequest->use_case }}</p>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Verification documents</h2>
            <div class="mt-3 space-y-2">
                @forelse($liveRequest->documents as $document)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line p-3 text-xs">
                        <div>
                            <p class="font-bold text-brand-950">{{ $document->label() }}</p>
                            <p class="mt-0.5 text-slate-500">{{ $document->original_name }} · {{ $document->humanSize() }} · uploaded {{ $document->uploaded_at?->format('j M Y g:ia') }}</p>
                        </div>
                        <a href="{{ route('admin.live-requests.documents.download', [$liveRequest, $document]) }}" class="btn btn-secondary btn-sm">Download</a>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No documents uploaded.</p>
                @endforelse
            </div>
            <p class="mt-3 text-[0.65rem] text-slate-500">Document downloads are audited. Handle these files as confidential KYC records.</p>
        </div>

        @if($liveRequest->admin_notes)
            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Review notes</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-slate-600">{{ $liveRequest->admin_notes }}</p>
                <p class="mt-2 text-[0.65rem] text-slate-500">Reviewed by {{ $liveRequest->reviewer?->name ?? 'system' }} {{ $liveRequest->reviewed_at?->diffForHumans() }}</p>
            </div>
        @endif
    </div>

    <div class="space-y-4">
        @if($liveRequest->status === 'pending')
            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Approve</h2>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">Confirm KYB/KYC, provider approval and approved corridors before approving.</p>
                <form method="POST" action="{{ route('admin.live-requests.approve', $liveRequest) }}" class="mt-3 space-y-3" onsubmit="return confirm('Approve live access for this developer?');">
                    @csrf
                    <textarea name="admin_notes" class="input min-h-20" placeholder="Approval notes (optional)"></textarea>
                    <button class="btn btn-primary w-full" type="submit">Approve live access</button>
                </form>
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Reject</h2>
                <form method="POST" action="{{ route('admin.live-requests.reject', $liveRequest) }}" class="mt-3 space-y-3" onsubmit="return confirm('Reject this application and notify the developer?');">
                    @csrf
                    <textarea name="reason" class="input min-h-20" required minlength="10" placeholder="Reason shown to the developer"></textarea>
                    <button class="btn btn-danger w-full" type="submit">Reject application</button>
                </form>
            </div>
        @else
            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Decision recorded</h2>
                <p class="mt-2 text-xs text-slate-500">Reviewed {{ $liveRequest->reviewed_at?->toDayDateTimeString() }} by {{ $liveRequest->reviewer?->name ?? 'system' }}.</p>
            </div>
        @endif

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Developer status</h2>
            <p class="mt-2 text-xs text-slate-600">Live access: <strong>{{ $liveRequest->user->live_access_status }}</strong></p>
            @if($liveRequest->user->live_access_approved_at)
                <p class="mt-1 text-xs text-slate-500">Approved {{ $liveRequest->user->live_access_approved_at->diffForHumans() }}</p>
            @endif
            <a href="{{ route('admin.api-clients.index', ['q' => $liveRequest->user->email]) }}" class="btn btn-secondary btn-sm mt-3">Admin API clients</a>
        </div>
    </div>
</div>
@endsection
