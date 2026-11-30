<?php

namespace App\Services\Compliance;

use App\Models\VerifiedEmailToken;
use App\Support\SecureToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

final class VerifiedEmailService
{
    public const COOKIE = 'nara_verified_email';

    public function remember(string $email, Request $request): string
    {
        $email = mb_strtolower(trim($email));
        $token = SecureToken::generate(64);
        $days = max(1, (int) config('compliance.verified_email.remember_days', 180));

        VerifiedEmailToken::query()->create([
            'email_hash' => hash('sha256', $email),
            'token_hash' => SecureToken::hash($token),
            'verified_at' => now(),
            'expires_at' => now()->addDays($days),
            'last_used_at' => now(),
            'ip_address' => $request->ip(),
            'user_agent_hash' => $this->userAgentHash($request),
        ]);

        Cookie::queue(Cookie::make(
            name: self::COOKIE,
            value: $token,
            minutes: $days * 60 * 24,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        ));

        return $token;
    }

    public function isVerified(Request $request, string $email): bool
    {
        $email = mb_strtolower(trim($email));

        if ($email === '') {
            return false;
        }

        $token = (string) $request->cookie(self::COOKIE);

        if ($token === '') {
            return false;
        }

        $record = VerifiedEmailToken::query()
            ->where('token_hash', SecureToken::hash($token))
            ->first();

        if ($record === null || ! $record->isValid()) {
            return false;
        }

        if (! hash_equals($record->email_hash, hash('sha256', $email))) {
            return false;
        }

        $record->forceFill([
            'last_used_at' => now(),
            'use_count' => $record->use_count + 1,
        ])->save();

        return true;
    }

    public function forget(Request $request): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE, '/'));
    }

    private function userAgentHash(Request $request): ?string
    {
        $agent = trim((string) $request->userAgent());

        return $agent !== '' ? hash('sha256', mb_substr($agent, 0, 500)) : null;
    }
}
