@extends('layouts.app')

@section('title', 'Verification link unavailable')

@section('content')
<div class="min-h-[calc(100vh-4rem)] bg-canvas py-12">
    <div class="container-nara max-w-lg">
        <div class="card p-8 text-center">
            <x-logo />
            <h1 class="mt-5 text-2xl font-extrabold text-brand-950">This verification link is not available</h1>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">The link may have expired, already been used, or been replaced by a newer invitation. Contact NARA support to request a new verification link.</p>
            <a href="{{ route('contact') }}" class="btn btn-primary mt-5">Contact support</a>
        </div>
    </div>
</div>
@endsection
