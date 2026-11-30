<?php

namespace App\Enums;

enum AdminRole: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Finance = 'finance';
    case Compliance = 'compliance';
    case Auditor = 'auditor';
    case Support = 'support';
    case ReadOnly = 'read_only';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super administrator',
            self::Admin => 'Administrator',
            self::Finance => 'Finance',
            self::Compliance => 'Compliance',
            self::Auditor => 'Auditor',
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
        return in_array($this, [self::SuperAdmin, self::Admin, self::Finance], true);
    }

    public function canViewSensitiveData(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::Finance, self::Compliance], true);
    }

    public function canReviewKyc(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::Finance, self::Compliance], true);
    }

    public function canViewRiskIntelligence(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::Compliance, self::Auditor], true);
    }

    public function canManageRisk(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::Compliance], true);
    }

    public function isReadOnly(): bool
    {
        return in_array($this, [self::Auditor, self::ReadOnly], true);
    }
}
