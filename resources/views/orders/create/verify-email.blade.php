@extends('layouts.app')

@section('title', 'Confirm your email')

@section('content')
<div class="container-nara max-w-3xl py-10 sm:py-14">
    <x-wizard-progress :steps="[1 => 'Currency', 2 => 'Amount', 3 => 'Bank', 4 => 'Review']" :current="3" />

    <div class="mt-8">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">One more check</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Confirm your email</h1>
        @if($sendFailed ?? false)
            <p class="mt-2 text-sm leading-relaxed text-amber-800">We could not send the code automatically. Click <strong>Send / resend code</strong> below to try again.</p>
        @else
            <p class="mt-2 text-sm leading-relaxed text-slate-600">We sent a 6-digit code to <strong class="text-brand-950">{{ $email }}</strong>. Confirming your email protects your payment request and helps prevent fraud.</p>
            <p class="mt-1 text-xs text-slate-500">The code is sent automatically. Use resend only if it does not arrive.</p>
        @endif
    </div>

    @include('partials.flashes')

    @include('partials.settlement-country')

    <div class="card mt-7 p-6">
        <form method="POST" action="{{ route('create.verify-email.send') }}">
            @csrf
            <button class="btn btn-secondary w-full" type="submit">Send / resend code</button>
        </form>

        <form method="POST" action="{{ route('create.verify-email.verify') }}" class="mt-5 space-y-3">
            @csrf
            <div>
                <label class="field-label" for="code">Verification code</label>
                <input class="input text-center text-lg tracking-[0.3em]" id="code" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required>
                @error('code')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary h-11 w-full" type="submit">Confirm email and continue</button>
        </form>

        <p class="mt-5 text-center text-xs text-slate-500"><a href="{{ route('create.beneficiary') }}" class="font-extrabold text-brand-900 underline">← Change email or bank details</a></p>
    </div>
</div>
@endsection
