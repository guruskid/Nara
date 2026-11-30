@extends('layouts.app')

@section('title', 'Team')
@section('description', 'Manage your NARA organisation, members and roles.')

@section('content')
<div class="container-nara py-8 sm:py-12">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer portal</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">{{ $organisation->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">Share API clients, orders, webhooks and statements with your team.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($organisations->count() > 1)
                <form method="POST" action="{{ route('developer.organisation.switch') }}" class="flex items-center gap-2">
                    @csrf
                    <select class="input h-9 py-1 text-xs" name="organisation_id" onchange="this.form.submit()">
                        @foreach($organisations as $option)
                            <option value="{{ $option->id }}" @selected($option->id === $organisation->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
            <a href="{{ route('developer.dashboard') }}" class="btn btn-secondary btn-sm">Back to dashboard</a>
        </div>
    </div>

    @include('partials.flashes')

    @if($canManage)
        <form method="POST" action="{{ route('developer.organisation.update') }}" class="card mt-6 p-5">
            @csrf
            @method('PATCH')
            <h2 class="text-sm font-extrabold text-brand-950">Organisation settings</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="name">Organisation name</label>
                    <input class="input" id="name" name="name" value="{{ old('name', $organisation->name) }}" maxlength="120" required>
                    @error('name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="brand_name">Payment page brand name <span class="font-normal text-slate-400">(optional)</span></label>
                    <input class="input" id="brand_name" name="brand_name" value="{{ old('brand_name', $organisation->brand_name) }}" maxlength="80" placeholder="Shown on API-created payment pages">
                    @error('brand_name')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="brand_color">Accent colour</label>
                    <input class="input h-10" id="brand_color" name="brand_color" type="color" value="{{ old('brand_color', $organisation->brand_color ?: '#064E3B') }}">
                    @error('brand_color')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="flex items-end">
                    <button class="btn btn-primary btn-sm" type="submit">Save settings</button>
                </div>
            </div>
        </form>
    @endif

    <div class="card mt-5 overflow-hidden">
        <div class="border-b border-line px-5 py-4">
            <h2 class="text-sm font-extrabold text-brand-950">Members</h2>
            <p class="mt-0.5 text-xs text-slate-500">Owners and admins manage keys, webhooks and members. Developers can view shared resources.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Member</th><th>Email</th><th>Role</th><th></th></tr></thead>
                <tbody>
                    @foreach($members as $member)
                        <tr>
                            <td class="font-bold text-brand-950">{{ $member->user?->name }}</td>
                            <td class="text-xs text-slate-600">{{ $member->user?->email }}</td>
                            <td>
                                @if($member->role === 'owner')
                                    <span class="badge badge-green">Owner</span>
                                @elseif($canManage && ($isOwner || $member->role === 'developer'))
                                    <form method="POST" action="{{ route('developer.organisation.members.update', $member) }}" class="flex items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <select class="input h-8 py-1 text-xs" name="role" onchange="this.form.submit()">
                                            <option value="admin" @selected($member->role === 'admin')>Admin</option>
                                            <option value="developer" @selected($member->role === 'developer')>Developer</option>
                                        </select>
                                    </form>
                                @else
                                    <span class="badge badge-slate">{{ ucfirst($member->role) }}</span>
                                @endif
                            </td>
                            <td>
                                @if($member->role !== 'owner' && ($canManage || $member->user_id === $user->id))
                                    @if($isOwner || $member->user_id === $user->id || $member->role === 'developer')
                                        <form method="POST" action="{{ route('developer.organisation.members.destroy', $member) }}" onsubmit="return confirm('Remove this member?');">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-secondary btn-sm text-red-700" type="submit">{{ $member->user_id === $user->id ? 'Leave' : 'Remove' }}</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($canManage)
        <form method="POST" action="{{ route('developer.organisation.members.store') }}" class="card mt-5 p-5">
            @csrf
            <h2 class="text-sm font-extrabold text-brand-950">Invite by email</h2>
            <p class="mt-0.5 text-xs text-slate-500">Existing developer accounts are added immediately. New emails receive a 7-day invitation link.</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_12rem_auto]">
                <div>
                    <label class="field-label" for="email">Email</label>
                    <input class="input" id="email" name="email" type="email" value="{{ old('email') }}" required>
                    @error('email')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="role">Role</label>
                    <select class="input" id="role" name="role">
                        <option value="developer" @selected(old('role') === 'developer')>Developer</option>
                        <option value="admin" @selected(old('role') === 'admin')>Admin</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button class="btn btn-primary" type="submit">Add member</button>
                </div>
            </div>
        </form>
    @endif

    @if($canManage && $invitations->isNotEmpty())
        <div class="card mt-5 overflow-hidden">
            <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Pending invitations</h2></div>
            <div class="overflow-x-auto">
                <table class="table-nara">
                    <thead><tr><th>Email</th><th>Role</th><th>Expires</th></tr></thead>
                    <tbody>
                        @foreach($invitations as $invitation)
                            <tr>
                                <td class="text-xs">{{ $invitation->email }}</td>
                                <td><span class="badge badge-slate">{{ ucfirst($invitation->role) }}</span></td>
                                <td class="text-xs text-slate-500">{{ $invitation->expires_at?->format('j M Y') ?? 'No expiry' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
