<?php

namespace App\Enums;

enum AdminRole: string
{
    case SuperAdmin = 'super_admin';
    case Finance = 'finance';
    case Support = 'support';
    case ReadOnly = 'read_only';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super administrator',
            self::Finance => 'Finance',
            self::Support => 'Support',
            self::ReadOnly => 'Read only',
        };
    }

    public function canManageSettings(): bool
    {
        return $this === self::SuperAdmin;
    }

    public function canManageMoney(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Finance], true);
    }

    public function canViewSensitiveData(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Finance, self::Support], true);
    }
}
