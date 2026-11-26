<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case Unverified = 'unverified';
    case Pending = 'pending';
    case Verified = 'verified';
    case Failed = 'failed';
    case NameMismatch = 'name_mismatch';

    public function label(): string
    {
        return match ($this) {
            self::Unverified => 'Not verified',
            self::Pending => 'Verification pending',
            self::Verified => 'Verified',
            self::Failed => 'Verification failed',
            self::NameMismatch => 'Name mismatch',
        };
    }
}
