<?php

namespace App\Support;

use Illuminate\Support\Str;

final class SecureToken
{
    public const LENGTH = 48;

    public static function generate(int $length = self::LENGTH): string
    {
        return Str::random($length);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function matches(string $token, ?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            return false;
        }

        return hash_equals($hash, self::hash($token));
    }

    public static function reference(string $prefix = 'NARA'): string
    {
        return strtoupper($prefix).'-'.strtoupper(Str::random(10));
    }
}
