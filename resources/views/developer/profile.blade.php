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

    <div class="card mt-4 p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Your data</h2>
        <p class="mt-1 text-xs leading-relaxed text-slate-500">Download a JSON copy of your account, API clients, live access request, saved beneficiaries and recent payment orders.</p>
        <a href="{{ route('developer.profile.export') }}" class="btn btn-secondary btn-sm mt-3">Download my data</a>

        <div class="mt-5 border-t border-line pt-4">
            <h3 class="text-xs font-extrabold text-red-800">Delete account</h3>
            @if($deletionRequest)
                <p class="mt-1 text-xs text-slate-600">A deletion request is pending review since {{ $deletionRequest->requested_at?->format('j M Y') }}.</p>
                <form method="POST" action="{{ route('developer.profile.deletion.cancel') }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-secondary btn-sm" type="submit">Cancel request</button>
                </form>
            @else
                <p class="mt-1 text-xs leading-relaxed text-slate-500">Deletion is reviewed by support to preserve financial records required by law. Your account stays active until the request is processed.</p>
                <form method="POST" action="{{ route('developer.profile.deletion') }}" class="mt-3 space-y-3" onsubmit="return confirm('Submit an account deletion request?');">
                    @csrf
                    <div>
                        <label class="field-label" for="reason">Reason (optional)</label>
                        <textarea class="input min-h-20" id="reason" name="reason" maxlength="1000">{{ old('reason') }}</textarea>
                        @error('reason')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <label class="flex items-start gap-2 text-xs text-slate-600">
                        <input type="checkbox" name="confirm_deletion" value="1" class="mt-0.5 h-4 w-4 rounded border-line text-red-700" required>
                        I understand my account will be deactivated and my API keys revoked after review.
                    </label>
                    @error('confirm_deletion')<p class="error">{{ $message }}</p>@enderror
                    <button class="btn btn-secondary btn-sm text-red-700" type="submit">Request account deletion</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
