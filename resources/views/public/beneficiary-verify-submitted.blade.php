@extends('layouts.app')

@section('title', 'Verification submitted')

@section('content')
<div class="min-h-[calc(100vh-4rem)] bg-canvas py-12">
    <div class="container-nara max-w-lg">
        <div class="card p-8 text-center">
            <x-logo />
            <h1 class="mt-5 text-2xl font-extrabold text-brand-950">{{ $pending ? 'Verification submitted' : 'Verification processed' }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">
                @if($pending)
                    Your information has been received. The payment remains on hold while verification is reviewed. We will email you when a decision is available.
                @else
                    Your verification has been processed. We will email you with the outcome and settlement status.
                @endif
            </p>
            <a href="{{ route('home') }}" class="btn btn-secondary mt-5">Back to NARA</a>
        </div>
    </div>
</div>
@endsection
