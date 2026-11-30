<?php

return [
    'device' => [
        'driver' => 'local',
        'endpoint' => null,
        'api_key' => null,
        'timeout' => 10,
    ],

    'behavioural' => [
        'driver' => 'local',
        'endpoint' => null,
        'api_key' => null,
        'timeout' => 10,
        'thresholds' => [
            'new_device_minutes' => 10,
            'orders_24h' => 20,
            'distinct_beneficiaries' => 3,
            'shared_ip_devices' => 3,
            'api_key_orders_24h' => 100,
        ],
    ],

    'thresholds' => [
        'shared_device_accounts' => 3,
        'shared_ip_accounts' => 3,
        'shared_bank_accounts' => 2,
        'shared_email_accounts' => 3,
        'shared_phone_accounts' => 3,
        'new_accounts_24h' => 3,
        'name_similarity' => 90,
    ],
];
