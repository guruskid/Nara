<?php

namespace App\Services\Collections;

final class CollectionOutcome
{
    public const ACCEPTED = 'accepted';

    public const DUPLICATE = 'duplicate';

    public const MISMATCH = 'mismatch';

    public const LATE = 'late';

    public const FAILED = 'failed';

    public const IGNORED = 'ignored';

    public const UNMATCHED = 'unmatched';

    public const MISROUTED = 'misrouted';

    public static function isSettlementEligible(string $outcome): bool
    {
        return $outcome === self::ACCEPTED;
    }
}
