<?php

use App\Services\Payments\Providers\FincraProvider;
use App\Services\Payments\Providers\FlutterwaveProvider;
use App\Services\Payments\Providers\MonnifyProvider;
use App\Services\Payments\Providers\SandboxProvider;

return [
    'default' => env('NARA_PAYMENT_PROVIDER', 'sandbox'),

    'http' => [
        'timeout' => (int) env('PAYMENT_PROVIDER_TIMEOUT', 20),
        'connect_timeout' => (int) env('PAYMENT_PROVIDER_CONNECT_TIMEOUT', 10),
        'retry_times' => (int) env('PAYMENT_PROVIDER_RETRY_TIMES', 2),
        'retry_sleep_ms' => (int) env('PAYMENT_PROVIDER_RETRY_SLEEP', 250),
    ],

    'health' => [
        'failure_threshold' => (int) env('PAYMENT_PROVIDER_FAILURE_THRESHOLD', 5),
        'failure_window_minutes' => (int) env('PAYMENT_PROVIDER_FAILURE_WINDOW', 10),
        'cooldown_seconds' => (int) env('PAYMENT_PROVIDER_COOLDOWN', 120),
    ],

    'providers' => [
        'sandbox' => [
            'name' => 'NARA Sandbox',
            'driver' => SandboxProvider::class,
            'enabled' => env('NARA_SANDBOX_ENABLED', env('APP_ENV') !== 'production'),
            'base_url' => env('NARA_SANDBOX_BASE_URL', env('APP_URL')),
            'webhook_secret' => env('NARA_SANDBOX_WEBHOOK_SECRET', 'sandbox-webhook-secret'),
            'ngn_settlement_rate' => env('NARA_SANDBOX_USD_NGN_RATE', '1500.00000000'),
        ],

        'monnify' => [
            'name' => 'Monnify',
            'driver' => MonnifyProvider::class,
            'enabled' => env('MONNIFY_ENABLED', false),
            'base_url' => env('MONNIFY_BASE_URL', 'https://sandbox.monnify.com'),
            'api_key' => env('MONNIFY_API_KEY'),
            'secret_key' => env('MONNIFY_SECRET_KEY'),
            'contract_code' => env('MONNIFY_CONTRACT_CODE'),
            'source_account_number' => env('MONNIFY_SOURCE_ACCOUNT_NUMBER'),
            'webhook_secret' => env('MONNIFY_SECRET_KEY'),
        ],

        'flutterwave' => [
            'name' => 'Flutterwave',
            'driver' => FlutterwaveProvider::class,
            'enabled' => env('FLUTTERWAVE_ENABLED', false),
            'base_url' => env('FLUTTERWAVE_BASE_URL', 'https://api.flutterwave.com/v3'),
            'secret_key' => env('FLUTTERWAVE_SECRET_KEY'),
            'webhook_secret' => env('FLUTTERWAVE_WEBHOOK_SECRET_HASH'),
            'currency' => 'NGN',
        ],

        'fincra' => [
            'name' => 'Fincra',
            'driver' => FincraProvider::class,
            'enabled' => env('FINCRA_ENABLED', false),
            'base_url' => env('FINCRA_BASE_URL', 'https://sandboxapi.fincra.com'),
            'api_key' => env('FINCRA_API_KEY'),
            'business_id' => env('FINCRA_BUSINESS_ID'),
            'webhook_secret' => env('FINCRA_WEBHOOK_SECRET'),
            'payout_payment_destination' => env('FINCRA_PAYOUT_DESTINATION', 'bank_account'),
            'usd_collection_enabled' => env('FINCRA_USD_COLLECTION_ENABLED', false),
        ],
    ],
];
