@php($turnstile = app(\App\Services\Security\TurnstileService::class))

@if($turnstile->enabled())
    <div class="w-full min-w-0 max-w-[400px]">
        <div
            class="cf-turnstile w-full"
            data-sitekey="{{ $turnstile->siteKey() }}"
            data-theme="light"
            data-size="flexible"
            style="min-height: 65px;"
        ></div>
        @error('cf-turnstile-response')
            <p class="error">{{ $message }}</p>
        @enderror
    </div>
@endif
