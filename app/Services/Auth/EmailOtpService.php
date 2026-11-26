<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

final class EmailOtpService
{
    private const TTL_SECONDS = 600;

    private const MAX_ATTEMPTS = 5;

    public function send(string $guard, int $id, string $email, string $name): void
    {
        $code = (string) random_int(100000, 999999);

        Cache::put($this->key($guard, $id), [
            'hash' => Hash::make($code),
            'email' => $email,
            'attempts' => 0,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS)->timestamp,
        ], self::TTL_SECONDS);

        try {
            Mail::raw(
                "Hello {$name},\n\nYour NARA verification code is: {$code}\n\nThis code expires in 10 minutes. If you did not try to sign in, change your password immediately.\n\nNARA",
                function ($message) use ($email): void {
                    $message->to($email)->subject('Your NARA verification code');
                },
            );
        } catch (\Throwable $exception) {
            Cache::forget($this->key($guard, $id));

            Log::error('Unable to send NARA email MFA code', [
                'guard' => $guard,
                'message' => $exception->getMessage(),
            ]);

            throw new RuntimeException('We could not send the email code. Please try again.');
        }
    }

    public function verify(string $guard, int $id, string $code): bool
    {
        $key = $this->key($guard, $id);
        $payload = Cache::get($key);

        if (! is_array($payload)) {
            return false;
        }

        if (($payload['expires_at'] ?? 0) < now()->timestamp) {
            Cache::forget($key);

            return false;
        }

        if (($payload['attempts'] ?? 0) >= self::MAX_ATTEMPTS) {
            Cache::forget($key);

            return false;
        }

        if (Hash::check(trim($code), (string) ($payload['hash'] ?? ''))) {
            Cache::forget($key);

            return true;
        }

        $payload['attempts'] = (int) ($payload['attempts'] ?? 0) + 1;
        Cache::put($key, $payload, max(1, ((int) $payload['expires_at']) - now()->timestamp));

        return false;
    }

    public function hasActiveCode(string $guard, int $id): bool
    {
        $payload = Cache::get($this->key($guard, $id));

        return is_array($payload) && ($payload['expires_at'] ?? 0) >= now()->timestamp;
    }

    public function codeExpiresInSeconds(string $guard, int $id): ?int
    {
        $payload = Cache::get($this->key($guard, $id));

        if (! is_array($payload)) {
            return null;
        }

        return max(0, ((int) $payload['expires_at']) - now()->timestamp);
    }

    private function key(string $guard, int $id): string
    {
        return 'mfa-email:'.$guard.':'.$id;
    }
}
