@php($turnstile = app(\App\Services\Security\TurnstileService::class))

@if($turnstile->enabled())
    <div class="space-y-1">
        <div class="cf-turnstile" data-sitekey="{{ $turnstile->siteKey() }}" data-theme="light" data-size="flexible"></div>
        @error('cf-turnstile-response')
            <p class="error">{{ $message }}</p>
        @enderror
    </div>
@endif
