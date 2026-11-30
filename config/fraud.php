<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Fraud thresholds
    |--------------------------------------------------------------------------
    |
    | Values are in minor units (kobo/cents). These are code defaults; adjust
    | them here when the business risk policy changes.
    |
    */
    'thresholds' => [
        'review_amount_minor' => 200000000,
        'hold_amount_minor' => 1000000000,
        'velocity_orders_24h' => 20,
        'mule_payers_24h' => 10,
        'refund_ratio_percent' => 30,
        'beneficiary_change_hours' => 48,
        'dual_approval_threshold_minor' => 500000000,
    ],

    'monitoring' => [
        'enabled' => true,
        'structuring_count' => 5,
        'round_amount_count' => 5,
        'same_email_beneficiaries' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Screening provider
    |--------------------------------------------------------------------------
    |
    | No external sanctions/PEP provider is enabled by default. Records are
    | stored as "unscreened" and must be reviewed manually. Add a provider
    | adapter and credentials in code only after approval.
    |
    */
    'screening' => [
        'endpoint' => null,
        'api_key' => null,
    ],
];
