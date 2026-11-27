@extends('layouts.auth')

@section('title', 'Reset password')
@section('content')
<p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Account recovery</p>
<h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Choose a new password</h1>
<p class="mt-1 text-xs text-slate-500">Use at least 10 characters. Do not reuse a password from another service.</p>

<form method="POST" action="{{ route('password.store') }}" class="mt-6 space-y-4">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div>
        <label class="field-label" for="email">Email address</label>
        <input id="email" name="email" type="email" class="input" value="{{ old('email', $email) }}" required autocomplete="username">
        @error('email')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="field-label" for="password">New password</label>
        <input id="password" name="password" type="password" class="input" required autocomplete="new-password">
        @error('password')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="field-label" for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" class="input" required autocomplete="new-password">
    </div>
    <x-turnstile />
    <button class="btn btn-primary h-11 w-full" type="submit">Reset password</button>
</form>

<p class="mt-5 text-center text-xs text-slate-500"><a href="{{ route('login') }}" class="font-extrabold text-brand-900 underline">Back to sign in</a></p>
@endsection
