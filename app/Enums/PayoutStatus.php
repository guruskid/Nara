<?php

namespace App\Enums;

enum PayoutStatus: string
{
    case Pending = 'pending';
    case Initiated = 'initiated';
    case Processing = 'processing';
    case Successful = 'successful';
    case Failed = 'failed';
    case Reversed = 'reversed';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Initiated => 'Initiated',
            self::Processing => 'Processing',
            self::Successful => 'Successful',
            self::Failed => 'Failed',
            self::Reversed => 'Reversed',
            self::Unknown => 'Status unknown',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Successful, self::Failed, self::Reversed], true);
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::Successful => 'green',
            self::Failed, self::Reversed => 'red',
            self::Processing, self::Initiated => 'blue',
            default => 'amber',
        };
    }
}
