<?php

/*
|--------------------------------------------------------------------------
| Feature 20 – Coordination and donor dashboards with export
|--------------------------------------------------------------------------
*/

return [
    'share_expiry_days' => 30,          // default life of a donor link
    'max_share_expiry_days' => 365,

    /*
    | What a public donor link shows. Counts about complaints, protection cases and referrals between 1 and
    | min_count - 1 are replaced by "fewer than N": one or two cases in a single block can point at a person.
    | Internal oversight figures are left out altogether. The pages are rate-limited per visitor.
    */
    'donor' => [
        'requests_per_minute' => 30,
        'min_count' => 5,
        'sensitive_sections' => ['accountability', 'referrals'],
        'sensitive_block_columns' => ['grievances'],
        'hidden_sections' => ['privacy'],
    ],
    'periods' => [
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'quarter' => 'Last 90 days',
        'year' => 'Last 12 months',
        'all' => 'Since the start',
        'custom' => 'Custom dates',
    ],
    'default_period' => 'this_month',
    'organisation' => env('REPORTING_ORGANISATION', 'ReliefGrid – Camp 4 settlement programme'),
];
