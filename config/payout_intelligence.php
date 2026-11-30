<?php

return [
    'thresholds' => [
        'hold_score' => 70,
        'new_account_hours' => 24,
        'payout_velocity_24h' => 3,
        'shared_account_profiles' => 2,
        'name_similarity' => 75,
        'approval_valid_days' => 30,
        'bank_change_cooloff_hours' => 0,
        'payout_cooloff_hours' => 0,
    ],

    // Add bank codes only after a documented risk review.
    'high_risk_banks' => [],
];
