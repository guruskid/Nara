@extends('layouts.app')

@section('title', 'Contact NARA')
@section('description', 'Contact the NARA team about payment requests, USD collections, provider onboarding or a transaction.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara py-16 sm:py-20">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Contact</p>
        <h1 class="mt-3 text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">Talk to a human.</h1>
        <p class="mt-5 max-w-2xl text-base text-slate-600">For transaction issues, include the NARA reference. Never send your bank password, card PIN or one-time code.</p>
    </div>
</section>

<section class="py-14">
    <div class="container-nara grid gap-8 lg:grid-cols-[1fr_0.7fr]">
        <div class="card p-6 sm:p-8">
            @include('partials.flashes')
            @if(session('contact_success'))
                <x-alert :message="session('contact_success')" class="mb-4" />
            @endif
            <form method="POST" action="{{ route('contact.submit') }}" class="space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="name">Your name</label>
                        <input class="input @error('name') input-error @enderror" id="name" name="name" value="{{ old('name') }}" required autocomplete="name">
                        @error('name')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="field-label" for="email">Email address</label>
                        <input class="input @error('email') input-error @enderror" id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email">
                        @error('email')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="field-label" for="subject">Subject</label>
                    <input class="input @error('subject') input-error @enderror" id="subject" name="subject" value="{{ old('subject') }}" required>
                    @error('subject')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="message">How can we help?</label>
                    <textarea class="input min-h-36 @error('message') input-error @enderror" id="message" name="message" required>{{ old('message') }}</textarea>
                    @error('message')<p class="error">{{ $message }}</p>@enderror
                </div>
                <x-turnstile />
                <button class="btn btn-primary w-full sm:w-auto" type="submit">Send message</button>
            </form>
        </div>

        <div class="space-y-4">
            <div class="card p-6">
                <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Email</p>
                <a href="mailto:{{ $supportEmail }}" class="mt-2 block text-sm font-extrabold text-brand-900 hover:underline">{{ $supportEmail }}</a>
                @if($supportPhone)
                    <p class="mt-4 text-xs font-extrabold uppercase tracking-wider text-slate-500">Phone</p>
                    <p class="mt-2 text-sm font-extrabold text-brand-900">{{ $supportPhone }}</p>
                @endif
                <p class="mt-4 text-xs leading-relaxed text-slate-500">Business hours: Monday–Friday, 9am–6pm WAT. Transaction reviews outside business hours are handled as soon as possible.</p>
            </div>
            <x-notice title="Security reminder">
                NARA will never ask for your bank password, card PIN, full card number or OTP. If someone does, stop and contact us using the details on this page.
            </x-notice>
        </div>
    </div>
</section>
@endsection
