@extends('layouts.admin')

@section('title', 'Admin users')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Admin users</h1>
        <p class="mt-1 text-xs text-slate-500">Manage console access, roles and MFA. Every change is audited.</p>
    </div>
    <a href="{{ route('admin.users.create') }}" class="btn btn-primary btn-sm">Add admin</a>
</div>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <input class="input max-w-xs" name="q" value="{{ $search }}" placeholder="Search name or email">
        <button class="btn btn-secondary btn-sm" type="submit">Search</button>
        @if($search !== '')
            <a href="{{ route('admin.users.index') }}" class="btn btn-secondary btn-sm">Clear</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>MFA</th><th>Last login</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($admins as $admin)
                    <tr>
                        <td class="font-bold">{{ $admin->name }}</td>
                        <td class="text-xs text-slate-600">{{ $admin->email }}</td>
                        <td><span class="badge badge-slate">{{ $admin->role->label() }}</span></td>
                        <td>
                            <span class="badge {{ $admin->hasMfa() ? 'badge-green' : 'badge-amber' }}">{{ $admin->hasMfa() ? 'Enabled' : 'Not set' }}</span>
                        </td>
                        <td class="text-xs text-slate-500">{{ $admin->last_login_at?->format('j M Y, g:ia') ?? 'Never' }}</td>
                        <td><span class="badge {{ $admin->is_active ? 'badge-green' : 'badge-red' }}">{{ $admin->is_active ? 'Active' : 'Disabled' }}</span></td>
                        <td>
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <a href="{{ route('admin.users.edit', $admin) }}" class="btn btn-secondary btn-sm">Edit</a>
                                <form method="POST" action="{{ route('admin.users.toggle', $admin) }}">
                                    @csrf
                                    <button class="btn btn-secondary btn-sm" type="submit">{{ $admin->is_active ? 'Disable' : 'Enable' }}</button>
                                </form>
                                @if($admin->hasMfa())
                                    <form method="POST" action="{{ route('admin.users.reset-mfa', $admin) }}" onsubmit="return confirm('Reset MFA for this admin?');">
                                        @csrf
                                        <button class="btn btn-secondary btn-sm" type="submit">Reset MFA</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No admin users found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-line p-4">{{ $admins->links() }}</div>
</div>
@endsection
