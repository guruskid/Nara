<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Chargeback providers
    |--------------------------------------------------------------------------
    |
    | No live provider is enabled by default. Add a provider adapter and its
    | secret in code after the provider contract is approved. When the secret
    | is empty the webhook endpoint returns 503 instead of accepting events.
    |
    */
    'providers' => [
        'generic' => [
            'name' => 'Generic chargeback provider',
            'secret' => null,
            'signature_header' => 'X-Chargeback-Signature',
            'signature_algorithm' => 'sha256',
        ],
    ],
];
