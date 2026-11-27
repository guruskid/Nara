@extends('layouts.auth')

@section('title', 'Verify your email')
@section('content')
<p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Account security</p>
<h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Verify your email</h1>
<p class="mt-1 text-xs leading-relaxed text-slate-500">We sent a verification link to <strong>{{ $user->email }}</strong>. Verify it to create API keys and apply for live access.</p>

@if(session('success'))
    <div class="mt-4 rounded-xl border border-brand-100 bg-brand-50 px-4 py-3 text-xs font-semibold text-brand-900">{{ session('success') }}</div>
@endif

<form method="POST" action="{{ route('verification.send') }}" class="mt-5">
    @csrf
    <button class="btn btn-primary h-11 w-full" type="submit">Resend verification email</button>
</form>

<p class="mt-4 text-center text-xs text-slate-500">Already verified? <a href="{{ route('developer.dashboard') }}" class="font-extrabold text-brand-900 underline">Open dashboard</a></p>
<p class="mt-2 text-center text-[0.65rem] text-slate-500">If the email does not arrive, check spam or contact support.</p>
@endsection
