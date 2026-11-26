<?php

namespace App\Enums;

enum SettlementStatus: string
{
    case Pending = 'pending';
    case OnHold = 'on_hold';
    case AwaitingConversion = 'awaiting_conversion';
    case Converting = 'converting';
    case Ready = 'ready';
    case PayoutQueued = 'payout_queued';
    case PayoutProcessing = 'payout_processing';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::OnHold => 'On hold',
            self::AwaitingConversion => 'Awaiting conversion',
            self::Converting => 'Converting',
            self::Ready => 'Ready for payout',
            self::PayoutQueued => 'Payout queued',
            self::PayoutProcessing => 'Payout processing',
            self::Paid => 'Paid out',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::Paid => 'green',
            self::Failed, self::OnHold => 'red',
            self::PayoutProcessing, self::Converting, self::Ready => 'blue',
            self::PayoutQueued => 'amber',
            default => 'slate',
        };
    }
}
