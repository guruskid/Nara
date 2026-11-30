<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Settlement countries
    |--------------------------------------------------------------------------
    |
    | Only Nigeria is enabled today. Add a country here only after its payout
    | corridor, bank data and currency support have been approved and tested.
    |
    */
    'default_country' => 'NG',

    'countries' => [
        'NG' => [
            'name' => 'Nigeria',
            'currency' => 'NGN',
            'enabled' => true,
        ],
        'GH' => [
            'name' => 'Ghana',
            'currency' => 'GHS',
            'enabled' => false,
        ],
    ],
];
