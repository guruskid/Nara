<?php

namespace App\Enums;

enum WebhookStatus: string
{
    case Received = 'received';
    case Processing = 'processing';
    case Processed = 'processed';
    case Ignored = 'ignored';
    case Duplicate = 'duplicate';
    case Failed = 'failed';
    case InvalidSignature = 'invalid_signature';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Processing => 'Processing',
            self::Processed => 'Processed',
            self::Ignored => 'Ignored',
            self::Duplicate => 'Duplicate',
            self::Failed => 'Failed',
            self::InvalidSignature => 'Invalid signature',
        };
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::Processed => 'green',
            self::Failed, self::InvalidSignature => 'red',
            self::Duplicate => 'slate',
            default => 'amber',
        };
    }
}
