<?php

return [
    'brand' => [
        'name' => 'NARA',
        'domain' => env('NARA_DOMAIN', 'getnara.com'),
        'tagline' => 'Request. Receive. Done.',
        'support_email' => env('NARA_SUPPORT_EMAIL', 'support@getnara.com'),
        'support_phone' => env('NARA_SUPPORT_PHONE', ''),
        'company' => env('NARA_COMPANY_NAME', 'NARA'),
        'address' => env('NARA_COMPANY_ADDRESS', 'Lagos, Nigeria'),
    ],

    'colors' => [
        'primary' => '#064E3B',
        'secondary' => '#059669',
        'mint' => '#D1FAE5',
        'background' => '#F8FAF7',
        'charcoal' => '#17211D',
    ],

    'active_provider' => env('NARA_PAYMENT_PROVIDER', 'sandbox'),

    'collection_currencies' => [
        'NGN' => true,
        'USD' => env('NARA_USD_COLLECTIONS_ENABLED', false),
    ],

    'limits' => [
        'NGN' => [
            'min_minor' => (int) env('NARA_NGN_MIN_MINOR', 10000),
            'max_minor' => (int) env('NARA_NGN_MAX_MINOR', 5000000000),
        ],
        'USD' => [
            'min_minor' => (int) env('NARA_USD_MIN_MINOR', 500),
            'max_minor' => (int) env('NARA_USD_MAX_MINOR', 1000000),
        ],
    ],

    'expiry_options' => [
        15 => '15 minutes',
        30 => '30 minutes',
        60 => '1 hour',
        360 => '6 hours',
        1440 => '24 hours',
    ],

    'default_expiry_minutes' => (int) env('NARA_DEFAULT_EXPIRY_MINUTES', 60),

    'commission' => [
        'NGN' => [
            'percentage_basis_points' => (int) env('NARA_NGN_COMMISSION_BPS', 100),
            'fixed_minor' => (int) env('NARA_NGN_COMMISSION_FIXED_MINOR', 0),
            'minimum_minor' => (int) env('NARA_NGN_COMMISSION_MIN_MINOR', 0),
            'maximum_minor' => env('NARA_NGN_COMMISSION_MAX_MINOR'),
            'provider_fee_basis_points' => (int) env('NARA_NGN_PROVIDER_FEE_BPS', 0),
        ],
        'USD' => [
            'percentage_basis_points' => (int) env('NARA_USD_COMMISSION_BPS', 150),
            'fixed_minor' => (int) env('NARA_USD_COMMISSION_FIXED_MINOR', 0),
            'minimum_minor' => (int) env('NARA_USD_COMMISSION_MIN_MINOR', 0),
            'maximum_minor' => env('NARA_USD_COMMISSION_MAX_MINOR'),
            'provider_fee_basis_points' => (int) env('NARA_USD_PROVIDER_FEE_BPS', 0),
        ],
    ],

    'payout' => [
        'max_attempts' => (int) env('NARA_PAYOUT_MAX_ATTEMPTS', 5),
        'retry_backoff_minutes' => [5, 15, 60, 240, 720],
        'status_check_delay_seconds' => (int) env('NARA_PAYOUT_STATUS_DELAY', 60),
    ],

    'security' => [
        'order_token_bytes' => 48,
        'rate_limits' => [
            'create_order' => env('NARA_RATE_LIMIT_CREATE', '10,1'),
            'status_poll' => env('NARA_RATE_LIMIT_STATUS', '120,1'),
            'webhook' => env('NARA_RATE_LIMIT_WEBHOOK', '300,1'),
            'admin_login' => env('NARA_RATE_LIMIT_ADMIN_LOGIN', '5,1'),
            'bank_lookup' => env('NARA_RATE_LIMIT_BANK_LOOKUP', '15,1'),
        ],
        'mask_beneficiary_accounts' => true,
    ],

    'notifications' => [
        'email_enabled' => env('NARA_EMAIL_NOTIFICATIONS', true),
        'sms_enabled' => env('NARA_SMS_NOTIFICATIONS', false),
        'whatsapp_enabled' => env('NARA_WHATSAPP_NOTIFICATIONS', false),
        'sms_endpoint' => env('NARA_SMS_ENDPOINT'),
        'sms_api_key' => env('NARA_SMS_API_KEY'),
        'sms_sender' => env('NARA_SMS_SENDER', 'NARA'),
        'whatsapp_endpoint' => env('NARA_WHATSAPP_ENDPOINT'),
        'whatsapp_token' => env('NARA_WHATSAPP_TOKEN'),
    ],

    'sandbox' => [
        'enabled' => env('NARA_SANDBOX_ENABLED', env('APP_ENV') !== 'production'),
        'webhook_secret' => env('NARA_SANDBOX_WEBHOOK_SECRET', 'sandbox-webhook-secret'),
        'usd_rate' => env('NARA_SANDBOX_USD_NGN_RATE', '1500.00000000'),
    ],

    'compliance' => [
        'manual_review_threshold' => (int) env('NARA_MANUAL_REVIEW_THRESHOLD', 200000000),
        'sanctions_screening_enabled' => env('NARA_SANCTIONS_SCREENING', false),
        'kyc_required_for_usd' => true,
        'terms_version' => '2026-01',
    ],
];
