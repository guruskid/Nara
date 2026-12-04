<?php

namespace App\Enums;

enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Processing = 'processing';
    case Settled = 'settled';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case RequiresReview = 'requires_review';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Awaiting payment',
            self::Paid => 'Payment received',
            self::Processing => 'Processing settlement',
            self::Settled => 'Settled',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
            self::RequiresReview => 'Needs review',
            self::Failed => 'Failed',
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Settled, self::Cancelled, self::Expired], true);
    }

    public function acceptsPayment(): bool
    {
        return in_array($this, [self::AwaitingPayment, self::Expired], true);
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'amber',
            self::Paid, self::Processing => 'blue',
            self::Settled => 'green',
            self::Expired => 'slate',
            self::Cancelled => 'slate',
            self::RequiresReview => 'red',
            self::Failed => 'red',
        };
    }

    /**
     * Statuses this order status may move to. Same-status writes are always allowed.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::Paid, self::Expired, self::Cancelled, self::Failed, self::RequiresReview],
            self::Paid => [self::Processing, self::Settled, self::RequiresReview],
            self::Processing => [self::Settled, self::RequiresReview, self::Failed],
            self::RequiresReview => [self::Paid, self::Processing, self::Settled, self::Cancelled, self::Failed],
            self::Expired => [self::AwaitingPayment, self::Paid, self::Cancelled, self::Failed, self::RequiresReview],
            self::Cancelled => [self::Paid, self::RequiresReview],
            self::Failed => [self::Paid, self::RequiresReview],
            self::Settled => [self::RequiresReview],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return $status === $this || in_array($status, $this->allowedTransitions(), true);
    }
}
