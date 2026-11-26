<?php

namespace App\Enums;

enum CollectionStatus: string
{
    case Pending = 'pending';
    case Received = 'received';
    case Confirmed = 'confirmed';
    case Mismatch = 'mismatch';
    case Late = 'late';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Received => 'Received',
            self::Confirmed => 'Confirmed',
            self::Mismatch => 'Amount mismatch',
            self::Late => 'Late payment',
            self::Failed => 'Failed',
            self::Refunded => 'Refunded',
        };
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Received => 'blue',
            self::Confirmed => 'green',
            self::Mismatch, self::Late => 'red',
            self::Failed => 'red',
            self::Refunded => 'slate',
        };
    }
}
