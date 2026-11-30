@extends('layouts.auth')

@section('title', 'Admin password reset')
@section('content')
<p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Administrator recovery</p>
<h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Reset admin password</h1>
<p class="mt-1 text-xs leading-relaxed text-slate-500">Enter the email used for your NARA administrator account. Only active administrators receive a reset link.</p>

@if(session('status'))
    <div class="mt-4 rounded-xl border border-brand-100 bg-brand-50 px-4 py-3 text-xs font-semibold text-brand-900">{{ session('status') }}</div>
@endif

<form method="POST" action="{{ route('admin.password.email') }}" class="mt-6 space-y-4">
    @csrf
    <div>
        <label class="field-label" for="email">Admin email</label>
        <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autofocus autocomplete="username">
        @error('email')<p class="error">{{ $message }}</p>@enderror
    </div>
    <x-turnstile />
    <button class="btn btn-primary h-11 w-full" type="submit">Send reset link</button>
</form>

<p class="mt-5 text-center text-xs text-slate-500"><a href="{{ route('admin.login') }}" class="font-extrabold text-brand-900 underline">Back to admin sign in</a></p>
@endsection
