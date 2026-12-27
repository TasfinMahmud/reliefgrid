<?php

/*
|--------------------------------------------------------------------------
| Feature 20 – Coordination and donor dashboards with export
|--------------------------------------------------------------------------
*/

return [
    'share_expiry_days' => 30,          // default life of a donor link
    'max_share_expiry_days' => 365,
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
