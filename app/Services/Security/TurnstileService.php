<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class TurnstileService
{
    public function enabled(): bool
    {
        return (bool) config('services.turnstile.enabled', false);
    }

    public function siteKey(): ?string
    {
        return config('services.turnstile.site_key');
    }

    public function verify(?string $token, ?string $ip = null): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        if (blank($token)) {
            return false;
        }

        if (blank(config('services.turnstile.secret_key'))) {
            Log::critical('Turnstile is enabled but TURNSTILE_SECRET_KEY is missing. All captcha checks fail closed.');

            return false;
        }

        $response = Http::asForm()
            ->timeout(10)
            ->post((string) config('services.turnstile.verify_url'), [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]);

        if ($response->failed()) {
            Log::warning('Turnstile verification request failed', ['status' => $response->status()]);

            return false;
        }

        return (bool) $response->json('success', false);
    }
}
