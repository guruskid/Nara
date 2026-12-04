<?php

return [
    'brand' => [
        'name' => 'NARA',
        'domain' => env('NARA_DOMAIN', 'usenara.ng'),
        'tagline' => 'Request. Receive. Done.',
        'support_email' => env('NARA_SUPPORT_EMAIL', 'support@usenara.ng'),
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

    'force_https' => env('NARA_FORCE_HTTPS', true),

    'seo' => [
        'google_site_verification' => env('NARA_GOOGLE_SITE_VERIFICATION'),
        'bing_site_verification' => env('NARA_BING_SITE_VERIFICATION'),
    ],

    'collection_currencies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env(
            'NARA_ENABLED_COLLECTION_CURRENCIES',
            'NGN,USD,GHS,KES,ZAR,XOF,XAF,EGP,MAD,TZS,UGX,RWF,ZMW,MZN,BWP,NAD,MWK,AOA,ETB,DZD,TND,LYD,SDG,SSP,SOS,DJF,ERN,GMD,GNF,LRD,SLE,CVE,STN,MRU,CDF,BIF,KMF,MGA,MUR,SCR,SZL,LSL,ZWL'
        ))
    ))),

    'limits' => [
        'NGN' => [
            'min_minor' => (int) env('NARA_NGN_MIN_MINOR', 10000),
            'max_minor' => (int) env('NARA_NGN_MAX_MINOR', 5000000000),
        ],
        'USD' => [
            'min_minor' => (int) env('NARA_USD_MIN_MINOR', 500),
            'max_minor' => (int) env('NARA_USD_MAX_MINOR', 1000000),
        ],
        'AFRICA' => [
            'min_minor' => (int) env('NARA_AFRICA_MIN_MINOR', 1000),
            'max_minor' => (int) env('NARA_AFRICA_MAX_MINOR', 5000000000),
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

    /*
    |--------------------------------------------------------------------------
    | Expired request lifecycle
    |--------------------------------------------------------------------------
    |
    | Unpaid requests are never deleted outright. After expiry the creator can
    | keep the request alive; otherwise it is archived after the grace period.
    | Virtual account numbers are permanently retired and never reissued.
    |
    */
    'expiry' => [
        'archive_grace_days' => (int) env('NARA_EXPIRY_GRACE_DAYS', 7),
        'archive_grace_minutes' => (int) env('NARA_EXPIRY_GRACE_MINUTES', 10080),
        'keep_alive_hours' => [24, 72, 168],
        'max_extension_days' => (int) env('NARA_EXPIRY_MAX_EXTENSION_DAYS', 30),
        'max_extensions' => (int) env('NARA_EXPIRY_MAX_EXTENSIONS', 4),
    ],

    'commission' => [
        'NGN' => [
            'percentage_basis_points' => (int) env('NARA_NGN_COMMISSION_BPS', 200),
            'fixed_minor' => (int) env('NARA_NGN_COMMISSION_FIXED_MINOR', 0),
            'minimum_minor' => (int) env('NARA_NGN_COMMISSION_MIN_MINOR', 0),
            // NARA revenue is separate from provider costs and capped at ₦2,000.
            'maximum_minor' => (int) env('NARA_NGN_COMMISSION_MAX_MINOR', 500000),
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

    // Provider costs are pass-through costs, never NARA revenue. These
    // estimates are used only when the corresponding live provider is enabled.
    'provider_pricing' => [
        'collection' => [
            'sandbox' => [],
            'monnify' => [
                'default_method' => 'bank_transfer',
                'bank_transfer' => ['basis_points' => 150, 'maximum_minor' => 200000],
                'card' => ['basis_points' => 150, 'maximum_minor' => 200000],
            ],
            'flutterwave' => [
                'default_method' => 'bank_transfer',
                'bank_transfer' => ['basis_points' => 200],
                'card' => ['basis_points' => 200],
            ],
            'fincra' => [
                'default_method' => 'virtual_account',
                'bank_transfer' => ['basis_points' => 150, 'maximum_minor' => 200000],
                'virtual_account' => ['basis_points' => 100, 'maximum_minor' => 30000],
                'card' => ['basis_points' => 200],
            ],
            'squadco' => [
                'default_method' => 'virtual_account',
                'virtual_account' => ['basis_points' => 25, 'maximum_minor' => 100000],
            ],
        ],
    ],

    'payout' => [
        'max_attempts' => (int) env('NARA_PAYOUT_MAX_ATTEMPTS', 5),
        'retry_backoff_minutes' => [5, 15, 60, 240, 720],
        'status_check_delay_seconds' => (int) env('NARA_PAYOUT_STATUS_DELAY', 60),
    ],

    'recovery' => [
        'sla_hours' => (int) env('NARA_RECOVERY_SLA_HOURS', 24),
        'stale_alert_repeat_hours' => (int) env('NARA_RECOVERY_STALE_ALERT_REPEAT_HOURS', 12),
    ],

    'security' => [
        'require_admin_mfa' => (bool) env('NARA_REQUIRE_ADMIN_MFA', env('APP_ENV') === 'production'),
        'order_token_bytes' => 48,
        'rate_limits' => [
            'create_order' => env('NARA_RATE_LIMIT_CREATE', '10,1'),
            'status_poll' => env('NARA_RATE_LIMIT_STATUS', '120,1'),
            'webhook' => env('NARA_RATE_LIMIT_WEBHOOK', '300,1'),
            'admin_login' => env('NARA_RATE_LIMIT_ADMIN_LOGIN', '5,1'),
            'bank_lookup' => env('NARA_RATE_LIMIT_BANK_LOOKUP', '15,1'),
        ],
        'mask_beneficiary_accounts' => true,
        'admin_ip_allowlist' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('NARA_ADMIN_IP_ALLOWLIST', ''))
        ))),
    ],

    'notifications' => [
        'email_enabled' => env('NARA_EMAIL_NOTIFICATIONS', true),
        'admin_alert_emails' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('NARA_ADMIN_ALERT_EMAIL', env('NARA_SUPPORT_EMAIL', 'support@usenara.ng')))
        ))),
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
        // Test-only reference rates for the sandbox provider. Never used in production.
        'rates' => [
            'NGN' => '1.00000000',
            'USD' => (string) env('NARA_SANDBOX_USD_NGN_RATE', '1500.00000000'),
            'GBP' => '1900.00000000',
            'EUR' => '1620.00000000',
            'GHS' => '98.00000000',
            'KES' => '11.60000000',
            'ZAR' => '82.00000000',
            'XOF' => '2.50000000',
            'XAF' => '2.50000000',
            'EGP' => '30.50000000',
            'MAD' => '150.00000000',
            'TZS' => '0.58000000',
            'UGX' => '0.40000000',
            'RWF' => '1.10000000',
            'ZMW' => '55.00000000',
            'MZN' => '23.50000000',
            'BWP' => '110.00000000',
            'NAD' => '82.00000000',
            'MWK' => '0.86000000',
            'AOA' => '1.80000000',
            'ETB' => '27.00000000',
            'DZD' => '11.20000000',
            'TND' => '480.00000000',
            'LYD' => '310.00000000',
            'SDG' => '2.50000000',
            'SSP' => '1.30000000',
            'SOS' => '2.60000000',
            'DJF' => '8.40000000',
            'ERN' => '100.00000000',
            'GMD' => '21.00000000',
            'GNF' => '0.17000000',
            'LRD' => '7.70000000',
            'SLE' => '75.00000000',
            'CVE' => '14.80000000',
            'STN' => '67.00000000',
            'MRU' => '38.00000000',
            'CDF' => '0.55000000',
            'BIF' => '0.52000000',
            'KMF' => '3.30000000',
            'MGA' => '0.33000000',
            'MUR' => '32.00000000',
            'SCR' => '105.00000000',
            'SZL' => '82.00000000',
            'LSL' => '82.00000000',
            'ZWL' => '4.60000000',
        ],
    ],

    'compliance' => [
        'manual_review_threshold' => (int) env('NARA_MANUAL_REVIEW_THRESHOLD', 200000000),
        'sanctions_screening_enabled' => env('NARA_SANCTIONS_SCREENING', false),
        'kyc_required_for_usd' => true,
        'terms_version' => '2026-01',
    ],
];
