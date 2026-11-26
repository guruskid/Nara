@extends('layouts.app')

@section('title', 'Temporarily unavailable')
@section('content')
<div class="container-nara flex min-h-[60vh] max-w-xl flex-col items-center justify-center py-20 text-center">
    <x-logo />
    <p class="mt-8 text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Maintenance</p>
    <h1 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">We are making NARA better.</h1>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">New payment requests are paused while we perform maintenance. Existing payment pages and settlements continue to be processed. Please check back shortly.</p>
    <a href="{{ route('contact') }}" class="btn btn-secondary mt-6">Contact support</a>
</div>
@endsection
