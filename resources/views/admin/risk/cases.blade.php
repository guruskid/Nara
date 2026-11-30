@extends('layouts.admin')

@section('title', 'Compliance cases')

@php
    $canManage = auth('admin')->user()?->canManageRisk();
    // Keep the form open after a failed submit so the person sees their input and the errors.
    $formOpen = $canManage && ($errors->any() || filled(old('summary')));
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Compliance cases</h1>
        <p class="mt-1 text-sm text-slate-500">Fraud, sanctions, SAR/STR and dispute investigations.</p>
    </div>
    <div class="flex items-center gap-2">
        @if($canManage)
            <button type="button" id="open-case-btn" class="btn btn-primary btn-sm"
                    aria-expanded="{{ $formOpen ? 'true' : 'false' }}" aria-controls="case-form-panel">
                Open case
            </button>
        @endif
        <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
    </div>
</div>

@include('partials.flashes')

@if($errors->any())
    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
        <p class="font-bold">The case was not saved. Fix the following and try again:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- New case form: hidden until "Open case" is clicked --}}
@if($canManage)
<form id="case-form-panel" method="POST" action="{{ route('admin.risk.cases.store') }}"
      class="card mt-4 p-5 {{ $formOpen ? '' : 'hidden' }}">
    @csrf
    <h2 class="text-sm font-extrabold text-brand-950">New case</h2>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="field-label" for="type">Type</label>
            <select class="input" id="type" name="type">
                @foreach(['fraud' => 'Fraud', 'sar' => 'SAR', 'str' => 'STR', 'sanctions' => 'Sanctions', 'dispute' => 'Dispute'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="severity">Severity</label>
            <select class="input" id="severity" name="severity">
                @foreach(['low','medium','high','critical'] as $value)
                    <option value="{{ $value }}" @selected(old('severity', 'medium') === $value)>{{ ucfirst($value) }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="field-label" for="payment_order_id">Order ID <span class="font-normal text-slate-500">(optional)</span></label>
            <input class="input" id="payment_order_id" name="payment_order_id" type="number" min="1" value="{{ old('payment_order_id') }}">
        </div>
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label" for="summary">Summary</label>
            <input class="input" id="summary" name="summary" required maxlength="255" value="{{ old('summary') }}">
        </div>
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label" for="narrative">Narrative</label>
            <textarea class="input min-h-24" id="narrative" name="narrative" maxlength="10000">{{ old('narrative') }}</textarea>
        </div>
    </div>
    <div class="mt-4 flex items-center gap-2">
        <button class="btn btn-primary" type="submit">Create case</button>
        <button class="btn btn-secondary" type="button" id="cancel-case-btn">Cancel</button>
    </div>
</form>
@endif

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.risk.cases') }}" class="flex flex-wrap gap-2 border-b border-line p-4" role="search" aria-label="Filter cases">
        <select class="input max-w-[12rem]" name="status" aria-label="Case status">
            @foreach(['' => 'All statuses', 'open' => 'Open', 'investigating' => 'Investigating', 'closed' => 'Closed', 'filed' => 'Filed'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="divide-y divide-line">
        @forelse($cases as $case)
            <article class="p-5" aria-label="Case {{ $case->case_number }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-bold text-brand-950">{{ $case->case_number }}</span>
                            <span class="badge badge-slate">{{ ucfirst($case->type) }}</span>
                            <span class="badge {{ $case->severity === 'critical' ? 'badge-red' : ($case->severity === 'high' ? 'badge-amber' : 'badge-slate') }}">{{ ucfirst($case->severity) }}</span>
                            <span class="badge {{ in_array($case->status, ['closed', 'filed'], true) ? 'badge-green' : 'badge-amber' }}">{{ ucfirst($case->status) }}</span>
                        </div>
                        <p class="mt-2 text-sm font-bold text-brand-950">{{ $case->summary }}</p>
                        @if($case->order)
                            <a href="{{ route('admin.orders.show', $case->order) }}" class="text-xs font-bold text-brand-900 underline">{{ $case->order->public_reference }}</a>
                        @endif

                        <dl class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600">
                            <div class="flex gap-1"><dt class="text-slate-500">Owner</dt><dd class="font-medium">{{ $case->owner?->email ?? 'Unassigned' }}</dd></div>
                            <div class="flex gap-1"><dt class="text-slate-500">SLA due</dt><dd class="font-medium">{{ $case->sla_due_at?->format('j M Y, g:ia') ?? '—' }}</dd></div>
                            <div class="flex gap-1"><dt class="text-slate-500">Referral</dt><dd class="font-medium">{{ ucfirst($case->referral_status) }}</dd></div>
                            <div class="flex gap-1"><dt class="text-slate-500">Recovery</dt><dd class="font-medium tabular-nums">{{ \App\Support\Money::fromMinor((int) $case->recovery_amount_minor, \App\Enums\Currency::NGN)->format() }}</dd></div>
                            @if($case->victim_contacted_at)
                                <div class="flex gap-1"><dt class="text-slate-500">Victim contacted</dt><dd class="font-medium">{{ $case->victim_contacted_at->format('j M Y') }}</dd></div>
                            @endif
                        </dl>
                    </div>
                    @if($case->filing_reference)
                        <p class="text-xs text-slate-600"><span class="text-slate-500">Filed</span> <span class="font-mono font-medium">{{ $case->filing_reference }}</span></p>
                    @endif
                </div>

                @if($canManage)
                    <details class="mt-3 rounded-lg border border-line" @if($errors->any() && (int) old('case_id') === $case->id) open @endif>
                        <summary class="cursor-pointer select-none px-3 py-2 text-xs font-bold text-brand-900">Update case</summary>
                        <form method="POST" action="{{ route('admin.risk.cases.update', $case) }}" class="grid gap-3 border-t border-line p-3 sm:grid-cols-2 lg:grid-cols-4">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="case_id" value="{{ $case->id }}">

                            <div>
                                <label class="field-label" for="status-{{ $case->id }}">Status</label>
                                <select class="input" id="status-{{ $case->id }}" name="status">
                                    @foreach(['open','investigating','closed'] as $option)
                                        <option value="{{ $option }}" @selected($case->status === $option)>{{ ucfirst($option) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="field-label" for="severity-{{ $case->id }}">Severity</label>
                                <select class="input" id="severity-{{ $case->id }}" name="severity">
                                    @foreach(['low','medium','high','critical'] as $option)
                                        <option value="{{ $option }}" @selected($case->severity === $option)>{{ ucfirst($option) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="field-label" for="referral-{{ $case->id }}">Referral</label>
                                <select class="input" id="referral-{{ $case->id }}" name="referral_status">
                                    @foreach(['none' => 'No referral', 'referred' => 'Referred to law enforcement', 'accepted' => 'Referral accepted', 'declined' => 'Referral declined', 'closed' => 'Referral closed'] as $value => $label)
                                        <option value="{{ $value }}" @selected($case->referral_status === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="field-label" for="recovery-{{ $case->id }}">Recovery amount (NGN)</label>
                                <input class="input" id="recovery-{{ $case->id }}" name="recovery_amount" inputmode="decimal"
                                       value="{{ number_format($case->recovery_amount_minor / 100, 2, '.', '') }}">
                            </div>

                            <div class="sm:col-span-2">
                                <label class="field-label" for="narrative-{{ $case->id }}">Narrative / decision</label>
                                <input class="input" id="narrative-{{ $case->id }}" name="narrative" value="{{ $case->narrative }}">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="field-label" for="notes-{{ $case->id }}">Post-incident review notes</label>
                                <input class="input" id="notes-{{ $case->id }}" name="post_incident_notes" value="{{ $case->post_incident_notes }}">
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2 lg:col-span-4">
                                <label class="flex items-center gap-2 text-xs font-bold text-slate-600">
                                    <input type="checkbox" name="victim_contacted" value="1" class="rounded border-line text-brand-900" @checked($case->victim_contacted_at !== null)>
                                    Victim contacted
                                </label>
                                <button class="btn btn-primary btn-sm" type="submit">Save changes</button>
                            </div>
                        </form>
                    </details>

                    @if($case->status !== 'filed')
                        <form method="POST" action="{{ route('admin.risk.cases.file', $case) }}" class="mt-3 flex flex-wrap items-end gap-2">
                            @csrf
                            <div class="w-full max-w-xs">
                                <label class="field-label" for="filing-{{ $case->id }}">Filing reference</label>
                                <input class="input" id="filing-{{ $case->id }}" name="filing_reference" placeholder="NFIU / filing reference" required>
                            </div>
                            <button class="btn btn-secondary btn-sm" type="submit">Mark filed</button>
                        </form>
                    @endif
                @endif
            </article>
        @empty
            <div class="px-4 py-10 text-center">
                <p class="text-sm font-semibold text-slate-700">No cases</p>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $canManage ? 'Use “Open case” above to start an investigation.' : 'Cases will appear here when they are opened.' }}
                </p>
            </div>
        @endforelse
    </div>
    <div class="border-t border-line p-4">{{ $cases->withQueryString()->links() }}</div>
</div>

@if($canManage)
<script>
    (function () {
        var openBtn = document.getElementById('open-case-btn');
        var cancelBtn = document.getElementById('cancel-case-btn');
        var panel = document.getElementById('case-form-panel');
        if (!openBtn || !panel) return;

        function setOpen(open) {
            panel.classList.toggle('hidden', !open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                var first = document.getElementById('type');
                if (first) first.focus({ preventScroll: true });
            } else {
                openBtn.focus();
            }
        }

        openBtn.addEventListener('click', function () {
            setOpen(panel.classList.contains('hidden'));
        });
        if (cancelBtn) cancelBtn.addEventListener('click', function () { setOpen(false); });
        panel.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') setOpen(false);
        });
    })();
</script>
@endif
@endsection