@extends('layouts.app')

@section('title', 'Page not found')
@section('content')
<div class="container-nara flex min-h-[60vh] max-w-xl flex-col items-center justify-center py-20 text-center">
    <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">404</p>
    <h1 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">We could not find that page.</h1>
    <p class="mt-3 text-sm leading-relaxed text-slate-600">The link may be incomplete, expired or no longer valid. Payment request links contain a long secure token; make sure the whole link was copied.</p>
    <div class="mt-6 flex gap-3">
        <a href="{{ route('home') }}" class="btn btn-primary">Go home</a>
        <a href="{{ route('contact') }}" class="btn btn-secondary">Contact support</a>
    </div>
</div>
@endsection
