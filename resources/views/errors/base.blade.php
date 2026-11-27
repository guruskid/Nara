<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $code }} · {{ $title }} · NARA</title>
    <meta name="theme-color" content="#064E3B">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite('resources/css/app.css')
    @fonts
</head>
<body class="flex min-h-screen flex-col bg-canvas text-ink antialiased">
    <header class="border-b border-line bg-white/80">
        <div class="container-nara flex h-16 items-center justify-between">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5" aria-label="NARA home">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-[11px] bg-brand-900 shadow-sm ring-1 ring-brand-950/10">
                    <svg viewBox="0 0 40 40" class="h-6 w-6" fill="none" aria-hidden="true">
                        <path d="M11.5 29V11h4.2l8.6 10.4V11h4.2v18h-4.2l-8.6-10.4V29h-4.2Z" fill="white"/>
                    </svg>
                </span>
                <span class="text-[1.15rem] font-extrabold tracking-[0.2em] text-brand-900">NARA</span>
            </a>
            <span class="text-[0.65rem] font-extrabold uppercase tracking-[0.14em] text-slate-400">Request. Receive. Done.</span>
        </div>
    </header>

    <main class="flex flex-1 items-center justify-center px-5 py-12 sm:py-16">
        <div class="w-full max-w-xl">
            <div class="card overflow-hidden">
                <div class="border-b border-line bg-white px-6 py-7 sm:px-8">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">NARA</p>
                            <p class="mt-3 text-5xl font-extrabold tracking-[-0.05em] text-brand-950 sm:text-6xl">{{ $code }}</p>
                            <h1 class="mt-2 text-2xl font-extrabold tracking-[-0.03em] text-brand-950">{{ $title }}</h1>
                        </div>
                        <span class="badge {{ $tone ?? 'badge-amber' }}">{{ $status ?? 'Error' }}</span>
                    </div>
                    <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ $message }}</p>
                </div>

                <div class="px-6 py-6 sm:px-8">
                    @if(! empty($hint))
                        <div class="rounded-xl border border-line bg-canvas p-4 text-xs leading-relaxed text-slate-600">
                            <p class="font-extrabold text-brand-950">What you can do</p>
                            <p class="mt-1">{{ $hint }}</p>
                        </div>
                    @endif

                    <div class="mt-5 flex flex-col gap-2 sm:flex-row">
                        <a href="{{ route('home') }}" class="btn btn-primary">Back to NARA</a>
                        <button type="button" onclick="history.length > 1 ? history.back() : window.location.assign('{{ route('home') }}')" class="btn btn-secondary">Go back</button>
                        @if(! empty($showSupport))
                            <a href="{{ route('contact') }}" class="btn btn-secondary">Contact support</a>
                        @endif
                    </div>

                    <p class="mt-5 text-[0.65rem] leading-relaxed text-slate-500">
                        If this keeps happening, contact <a href="mailto:{{ config('nara.brand.support_email') }}" class="font-bold text-brand-900 underline">{{ config('nara.brand.support_email') }}</a>
                        and include the error code, the time, and the page you were trying to open. Never send your bank password, card PIN or OTP.
                    </p>
                </div>
            </div>

            <p class="mt-5 text-center text-[0.65rem] text-slate-500">NARA is a payment technology platform, not a bank.</p>
        </div>
    </main>
</body>
</html>
