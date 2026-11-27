@extends('layouts.auth')

@section('title', 'Sign in')
@section('content')
<p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer portal</p>
<h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Sign in</h1>
<p class="mt-1 text-xs text-slate-500">Sign in to your NARA developer account.</p>

<form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
    @csrf
    <div>
        <label class="field-label" for="email">Email address</label>
        <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autofocus autocomplete="username">
        @error('email')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="field-label" for="password">Password</label>
        <input id="password" name="password" type="password" class="input" required autocomplete="current-password">
        @error('password')<p class="error">{{ $message }}</p>@enderror
    </div>
    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
        <input type="checkbox" name="remember" value="1" class="rounded border-line">
        Keep me signed in
    </label>
    <x-turnstile />
    <button class="btn btn-primary h-11 w-full" type="submit">Sign in</button>
</form>

<div class="mt-5 flex items-center justify-between text-xs">
        <a href="{{ route('password.request') }}" class="font-bold text-brand-900 hover:underline">Forgot password?</a>
        <a href="{{ route('register') }}" class="font-extrabold text-brand-900 underline">Create account</a>
    </div>
@endsection
