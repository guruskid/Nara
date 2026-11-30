@extends('layouts.admin')

@section('title', 'Risk blocklist')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Risk blocklist</h1>
        <p class="mt-1 text-xs text-slate-500">Block email, email domain, phone, IP, device token or bank-account hash from new orders.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

@include('partials.flashes')

@if(auth('admin')->user()?->canManageRisk())
<form method="POST" action="{{ route('admin.risk.blocklist.store') }}" class="card mt-4 p-5">
    @csrf
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label class="field-label" for="type">Type</label>
            <select class="input" id="type" name="type">
                @foreach(['email' => 'Email address', 'email_domain' => 'Email domain', 'phone' => 'Phone', 'ip' => 'IP address', 'device' => 'Device hash', 'bank_account' => 'Bank account number'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="value">Value</label>
            <input class="input" id="value" name="value" value="{{ old('value') }}" required>
        </div>
        <div>
            <label class="field-label" for="label">Label</label>
            <input class="input" id="label" name="label" value="{{ old('label') }}" maxlength="120">
        </div>
        <div>
            <label class="field-label" for="expires_at">Expires <span class="font-normal text-slate-400">(optional)</span></label>
            <input class="input" id="expires_at" name="expires_at" type="date" value="{{ old('expires_at') }}">
        </div>
        <div class="flex items-end">
            <button class="btn btn-primary" type="submit">Block</button>
        </div>
        <div class="sm:col-span-2 lg:col-span-5">
            <label class="field-label" for="reason">Reason</label>
            <input class="input" id="reason" name="reason" value="{{ old('reason') }}" required maxlength="1000">
        </div>
    </div>
</form>
@endif

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Type</th><th>Label</th><th>Reason</th><th>Expires</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($identities as $identity)
                    <tr>
                        <td><span class="badge badge-slate">{{ $identity->type }}</span></td>
                        <td class="text-xs">{{ $identity->label ?? '—' }}</td>
                        <td class="max-w-md text-xs text-slate-600">{{ $identity->reason }}</td>
                        <td class="text-xs text-slate-500">{{ $identity->expires_at?->format('j M Y') ?? 'Never' }}</td>
                        <td><span class="badge {{ $identity->isActive() ? 'badge-red' : 'badge-slate' }}">{{ $identity->isActive() ? 'Active' : 'Inactive' }}</span></td>
                        <td>
                            @if($identity->active && auth('admin')->user()?->canManageRisk())
                                <form method="POST" action="{{ route('admin.risk.blocklist.destroy', $identity) }}" onsubmit="return confirm('Deactivate this blocklist entry?');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-secondary btn-sm" type="submit">Deactivate</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No blocked identities.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $identities->links() }}</div>
</div>
@endsection
