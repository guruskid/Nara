@extends('layouts.admin')

@section('title', 'Legal requests')

@php
    // Keep the form open after a failed submit so the person sees their input and the errors.
    $formOpen = $errors->any() || filled(old('agency')) || filled(old('subject_id')) || filled(old('legal_basis'));
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Legal &amp; law-enforcement requests</h1>
        <p class="mt-1 text-sm text-slate-500">Preservation holds, evidence packs and response tracking for authorised agencies.</p>
    </div>
    <button type="button" id="open-request-btn" class="btn btn-primary btn-sm"
            aria-expanded="{{ $formOpen ? 'true' : 'false' }}" aria-controls="request-form-panel">
        Record request
    </button>
</div>

@include('partials.flashes')

@if($errors->any())
    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
        <p class="font-bold">The request was not saved. Fix the following and try again:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Request form: hidden until "Record request" is clicked --}}
<form id="request-form-panel" method="POST" action="{{ route('admin.legal-requests.store') }}"
      class="card mt-4 p-5 {{ $formOpen ? '' : 'hidden' }}">
    @csrf
    <h2 class="text-sm font-extrabold text-brand-950">New legal request</h2>
    <p class="mt-1 text-xs text-slate-500">Saving places a preservation hold on the subject.</p>

    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="field-label" for="agency">Agency</label>
            <input class="input" id="agency" name="agency" required value="{{ old('agency') }}" placeholder="EFCC, NFIU, FBI…">
        </div>
        <div>
            <label class="field-label" for="agency_case_number">Agency case number</label>
            <input class="input" id="agency_case_number" name="agency_case_number" value="{{ old('agency_case_number') }}">
        </div>
        <div>
            <label class="field-label" for="request_type">Request type</label>
            <select class="input" id="request_type" name="request_type">
                @foreach(['preservation' => 'Preservation', 'subpoena' => 'Subpoena', 'court_order' => 'Court order', 'informal' => 'Informal', 'other' => 'Other'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('request_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="due_at">Response due</label>
            <input class="input" id="due_at" name="due_at" type="date" value="{{ old('due_at') }}">
        </div>
        <div>
            <label class="field-label" for="subject_type">Subject type</label>
            <select class="input" id="subject_type" name="subject_type">
                <option value="payment_order" @selected(old('subject_type') === 'payment_order')>Payment order</option>
                <option value="beneficiary" @selected(old('subject_type') === 'beneficiary')>Beneficiary</option>
            </select>
        </div>
        <div>
            <label class="field-label" for="subject_id">Subject ID</label>
            <input class="input" id="subject_id" name="subject_id" type="number" min="1" required value="{{ old('subject_id') }}">
            @error('subject_id')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="requester_name">Requester name</label>
            <input class="input" id="requester_name" name="requester_name" value="{{ old('requester_name') }}">
        </div>
        <div>
            <label class="field-label" for="requester_email">Requester email</label>
            <input class="input" id="requester_email" name="requester_email" type="email" value="{{ old('requester_email') }}">
        </div>
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label" for="legal_basis">Legal basis</label>
            <textarea class="input min-h-20" id="legal_basis" name="legal_basis" required maxlength="5000">{{ old('legal_basis') }}</textarea>
        </div>
        <div class="sm:col-span-2 lg:col-span-4">
            <label class="field-label" for="notes">Internal notes</label>
            <textarea class="input min-h-16" id="notes" name="notes" maxlength="5000">{{ old('notes') }}</textarea>
        </div>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-2">
        <button class="btn btn-primary" type="submit">Save request &amp; place hold</button>
        <button class="btn btn-secondary" type="button" id="cancel-request-btn">Cancel</button>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.legal-requests.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4" role="search" aria-label="Filter legal requests">
        <input class="input max-w-xs" name="q" type="search" value="{{ $search }}" placeholder="Reference, agency or order" aria-label="Search legal requests">
        <select class="input max-w-[12rem]" name="status" aria-label="Request status">
            <option value="">All statuses</option>
            @foreach($statuses as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <caption class="sr-only">Legal and law-enforcement requests</caption>
            <thead>
                <tr>
                    <th scope="col">Reference</th>
                    <th scope="col">Agency</th>
                    <th scope="col">Subject</th>
                    <th scope="col">Type</th>
                    <th scope="col">Status</th>
                    <th scope="col">Due</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $legalRequest)
                    <tr>
                        <td class="align-top font-mono text-xs font-bold">{{ $legalRequest->reference }}</td>
                        <td class="align-top text-xs">
                            <span class="font-medium text-slate-700">{{ $legalRequest->agency }}</span>
                            @if($legalRequest->agency_case_number)
                                <span class="block text-slate-500">{{ $legalRequest->agency_case_number }}</span>
                            @endif
                        </td>
                        <td class="align-top text-xs">{{ $legalRequest->order?->public_reference ?? ($legalRequest->beneficiary?->full_name ?? '—') }}</td>
                        <td class="align-top"><span class="badge badge-slate">{{ ucfirst(str_replace('_', ' ', $legalRequest->request_type)) }}</span></td>
                        <td class="align-top"><span class="badge {{ in_array($legalRequest->status, ['responded','closed'], true) ? 'badge-green' : 'badge-amber' }}">{{ ucfirst(str_replace('_', ' ', $legalRequest->status)) }}</span></td>
                        <td class="whitespace-nowrap align-top text-xs text-slate-500">{{ $legalRequest->due_at?->format('j M Y') ?? '—' }}</td>
                        <td class="align-top text-right"><a href="{{ route('admin.legal-requests.show', $legalRequest) }}" class="btn btn-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center">
                            <p class="text-sm font-semibold text-slate-700">No legal requests</p>
                            <p class="mt-1 text-xs text-slate-500">Use “Record request” above to log one and place a hold.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $requests->withQueryString()->links() }}</div>
</div>

<script>
    (function () {
        var openBtn = document.getElementById('open-request-btn');
        var cancelBtn = document.getElementById('cancel-request-btn');
        var panel = document.getElementById('request-form-panel');
        if (!openBtn || !panel) return;

        function setOpen(open) {
            panel.classList.toggle('hidden', !open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                var first = document.getElementById('agency');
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
@endsection