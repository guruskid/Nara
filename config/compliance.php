<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Beneficiary KYC
    |--------------------------------------------------------------------------
    |
    | These are code defaults. Administrators can override the thresholds,
    | mandatory flag, token expiry, attempts, reverification interval and
    | automatic release from Admin -> System settings -> Risk.
    |
    */
    'beneficiary_kyc' => [
        'thresholds_minor' => [
            'NGN' => 50000000,
            'USD' => 50000,
            'default' => 50000000,
        ],
        // Admin changes cannot go below these without a code deployment.
        'minimum_thresholds_minor' => [
            'NGN' => 10000000,
            'USD' => 10000,
            'default' => 10000000,
        ],
        'mandatory' => false,
        'token_expiry_hours' => 72,
        'otp_expiry_minutes' => 10,
        'max_attempts' => 5,
        'reverification_days' => 365,
        'auto_release' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | KYC provider
    |--------------------------------------------------------------------------
    |
    | "review" is the built-in staff review workflow. It never marks a
    | beneficiary verified automatically. Set this to "http" only after a
    | provider adapter and credentials have been approved and added in code.
    |
    */
    'payer_protection' => [
        'warning_threshold_minor' => 10000000,
        'cooloff_minutes' => 5,
        'require_acknowledgement' => true,
    ],

    'creator_email_otp' => [
        'required' => true,
        'expiry_minutes' => 10,
        'max_attempts' => 5,
    ],

    'verified_email' => [
        'remember_days' => 180,
    ],

    'identity_provider' => [
        'driver' => 'review',
        'endpoint' => null,
        'api_key' => null,
        'timeout' => 20,
    ],

    'kyc_provider' => [
        'driver' => 'review',
        'endpoint' => null,
        'api_key' => null,
        'webhook_secret' => null,
        'timeout' => 20,
    ],
];
