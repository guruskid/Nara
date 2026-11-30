<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Cumulative transaction limits
    |--------------------------------------------------------------------------
    |
    | These are NGN settlement limits in minor units (kobo). They apply to
    | collections and payouts, not just individual order counts. Change the
    | code defaults here when the business risk policy changes.
    |
    */
    'enabled' => true,

    'creator' => [
        'daily_minor' => 2_000_000_000,
        'monthly_minor' => 10_000_000_000,
    ],

    'beneficiary' => [
        'daily_minor' => 2_000_000_000,
        'monthly_minor' => 10_000_000_000,
    ],

    'device' => [
        'daily_minor' => 2_000_000_000,
    ],

    'ip' => [
        'daily_minor' => 4_000_000_000,
    ],

    'trusted' => [
        'min_successful_payouts' => 5,
        'multiplier' => 2.0,
    ],

    // Reaching this share of a limit raises a review before the hard hold.
    'review_ratio' => 0.8,
];
