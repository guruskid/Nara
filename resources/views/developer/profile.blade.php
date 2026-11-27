@extends('layouts.app')

@section('title', 'Profile & security')
@section('content')
<div class="container-nara max-w-3xl py-8 sm:py-12">
    @include('partials.flashes')

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('developer.dashboard') }}" class="text-xs font-bold text-slate-500 hover:text-brand-900">← Developer dashboard</a>
            <h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Profile &amp; security</h1>
            <p class="mt-1 text-xs text-slate-500">Manage your developer account, email verification and password.</p>
        </div>
        <a href="{{ route('developer.security') }}" class="btn btn-secondary btn-sm">MFA settings</a>
    </div>

    @if(! $user->hasVerifiedEmail())
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900">
            <p>Your email is not verified. Verify it before creating API keys.</p>
            <a href="{{ route('verification.notice') }}" class="btn btn-secondary btn-sm">Verify email</a>
        </div>
    @endif

    <form method="POST" action="{{ route('developer.profile.update') }}" class="card mt-5 p-5">
        @csrf
        @method('PATCH')
        <h2 class="text-sm font-extrabold text-brand-950">Account details</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <label class="field-label" for="name">Full name</label>
                <input id="name" name="name" class="input" value="{{ old('name', $user->name) }}" required>
                @error('name')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="company_name">Company</label>
                <input id="company_name" name="company_name" class="input" value="{{ old('company_name', $user->company_name) }}">
                @error('company_name')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="field-label" for="email">Email address</label>
                <input id="email" name="email" type="email" class="input" value="{{ old('email', $user->email) }}" required>
                @error('email')<p class="error">{{ $message }}</p>@enderror
                <p class="help">Changing your email requires verification again.</p>
            </div>
            <div>
                <label class="field-label" for="phone">Phone</label>
                <input id="phone" name="phone" type="tel" class="input" value="{{ old('phone', $user->phone) }}">
                @error('phone')<p class="error">{{ $message }}</p>@enderror
            </div>
        </div>
        <button class="btn btn-primary mt-4" type="submit">Save profile</button>
    </form>

    <form method="POST" action="{{ route('developer.profile.password') }}" class="card mt-4 p-5">
        @csrf
        @method('PUT')
        <h2 class="text-sm font-extrabold text-brand-950">Change password</h2>
        <div class="mt-4 space-y-4">
            <div>
                <label class="field-label" for="current_password">Current password</label>
                <input id="current_password" name="current_password" type="password" class="input" required autocomplete="current-password">
                @error('current_password')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="password">New password</label>
                    <input id="password" name="password" type="password" class="input" required autocomplete="new-password">
                    @error('password')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="password_confirmation">Confirm new password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input" required autocomplete="new-password">
                </div>
            </div>
        </div>
        <button class="btn btn-primary mt-4" type="submit">Change password</button>
    </form>
</div>
@endsection
