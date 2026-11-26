<?php

namespace App\Enums;

enum UserRole: string
{
    case Developer = 'developer';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Developer => 'Developer',
            self::Admin => 'Administrator',
        };
    }

    public function canUseDeveloperPortal(): bool
    {
        return $this === self::Developer;
    }
}
