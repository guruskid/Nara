@extends('layouts.admin')

@section('title', $admin->exists ? 'Edit admin user' : 'Add admin user')

@section('content')
<a href="{{ route('admin.users.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Admin users</a>
<h1 class="mt-1 text-xl font-extrabold tracking-tight text-brand-950">{{ $admin->exists ? 'Edit admin user' : 'Add admin user' }}</h1>

@include('partials.flashes')

<form method="POST" action="{{ $admin->exists ? route('admin.users.update', $admin) : route('admin.users.store') }}" class="card mt-4 max-w-3xl p-5">
    @csrf
    @if($admin->exists) @method('PUT') @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="field-label" for="name">Name</label>
            <input class="input" id="name" name="name" value="{{ old('name', $admin->name) }}" required>
            @error('name')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email', $admin->email) }}" required>
            @error('email')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="role">Role</label>
            <select class="input" id="role" name="role" required>
                @foreach($roles as $role)
                    <option value="{{ $role->value }}" @selected(old('role', $admin->role?->value) === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
            @error('role')<p class="error">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2 pt-6 text-xs font-bold text-slate-700">
            <input type="checkbox" name="is_active" value="1" class="rounded border-line" @checked(old('is_active', $admin->is_active))>
            Active
        </label>
        <div>
            <label class="field-label" for="password">Password {{ $admin->exists ? '(leave blank to keep current)' : '' }}</label>
            <input class="input" id="password" name="password" type="password" autocomplete="new-password" @required(! $admin->exists)>
            @error('password')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="password_confirmation">Confirm password</label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" @required(! $admin->exists)>
        </div>
    </div>

    <div class="mt-5 flex gap-2">
        <button class="btn btn-primary" type="submit">{{ $admin->exists ? 'Save changes' : 'Create admin' }}</button>
        <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Cancel</a>
    </div>
</form>
@endsection
