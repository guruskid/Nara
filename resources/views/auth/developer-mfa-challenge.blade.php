@extends('layouts.auth')

@section('title', 'Two-factor authentication')
@section('content')
<p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer security</p>
<h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Authenticator code</h1>
<p class="mt-1 text-xs leading-relaxed text-slate-500">Enter the 6-digit code for <strong>{{ $email }}</strong> to continue.</p>

@if(session('status'))
    <div class="mt-3 rounded-lg border border-brand-100 bg-brand-50 px-3 py-2 text-[0.7rem] font-semibold text-brand-900">{{ session('status') }}</div>
@endif
@if($emailCodeSent && ! $totpEnabled)
    <div class="mt-3 rounded-lg border border-brand-100 bg-brand-50 px-3 py-2 text-[0.7rem] text-brand-900">A code was emailed to {{ $emailMasked }}. It expires in 10 minutes.</div>
@endif
@if($emailError)
    <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-[0.7rem] text-red-700">{{ $emailError }}</div>
@endif
@if($errors->any())
    <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-[0.7rem] text-red-700">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('login.mfa.challenge.verify') }}" class="mt-5 space-y-4">
    @csrf
    <div>
        <label class="field-label" for="code">{{ $totpEnabled ? 'Authenticator or recovery code' : 'Email code' }}</label>
        <input id="code" name="code" inputmode="numeric" class="input font-mono text-lg tracking-[0.3em]" maxlength="12" required autofocus autocomplete="one-time-code" placeholder="000000">
    </div>
    <button class="btn btn-primary h-11 w-full" type="submit">Verify and continue</button>
</form>

@if($emailEnabled && $totpEnabled)
    <form method="POST" action="{{ route('login.mfa.challenge.email') }}" class="mt-3">
        @csrf
        <button class="btn btn-secondary btn-sm w-full" type="submit">Email me a code instead</button>
    </form>
@elseif($emailEnabled)
    <form method="POST" action="{{ route('login.mfa.challenge.email') }}" class="mt-3">
        @csrf
        <button class="text-xs font-bold text-brand-900 underline-offset-4 hover:underline" type="submit">Resend email code</button>
    </form>
@endif

<p class="mt-5 text-center text-[0.65rem] text-slate-500"><a href="{{ route('login') }}" class="font-bold text-brand-900 hover:underline">← Use a different account</a></p>
@endsection
