@extends('layouts.auth')

@section('title', 'Create developer account')
@section('content')
<p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer portal</p>
<h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Create your account</h1>
<p class="mt-1 text-xs text-slate-500">Normal registration for developers. Sandbox API keys are available immediately; live keys require administrator approval.</p>

<form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-4">
    @csrf
    <div>
        <label class="field-label" for="name">Full name</label>
        <input id="name" name="name" class="input" value="{{ old('name') }}" required autofocus autocomplete="name">
        @error('name')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="field-label" for="company_name">Company <span class="font-normal text-slate-400">(optional)</span></label>
        <input id="company_name" name="company_name" class="input" value="{{ old('company_name') }}" autocomplete="organization">
        @error('company_name')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="field-label" for="email">Email address</label>
        <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autocomplete="username">
        @error('email')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="field-label" for="password">Password</label>
            <input id="password" name="password" type="password" class="input" required autocomplete="new-password">
            @error('password')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" class="input" required autocomplete="new-password">
        </div>
    </div>
    <label class="flex items-start gap-2 text-xs leading-relaxed text-slate-600">
        <input type="checkbox" name="terms_accepted" value="1" class="mt-0.5 rounded border-line" required>
        <span>I agree to the <a href="{{ route('terms') }}" target="_blank" class="font-bold text-brand-900 underline">Terms</a> and <a href="{{ route('privacy') }}" target="_blank" class="font-bold text-brand-900 underline">Privacy Policy</a>.</span>
    </label>
    @error('terms_accepted')<p class="error">{{ $message }}</p>@enderror
    <x-turnstile />
    <button class="btn btn-primary h-11 w-full" type="submit">Create developer account</button>
</form>

<p class="mt-5 text-center text-xs text-slate-500">Already have an account? <a href="{{ route('login') }}" class="font-extrabold text-brand-900 underline">Sign in</a></p>
@endsection
