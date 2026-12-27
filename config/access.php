<?php

/*
|--------------------------------------------------------------------------
| Feature 19 – Data-access review (privacy audit)
|--------------------------------------------------------------------------
| Which page views are written to the access log, and the rules that turn
| unusual patterns into flags for a manager to review.
*/

return [
    // Named routes whose response shows one person's or household's data. The route's first model
    // parameter becomes the subject (its code is kept, never a name). `sensitive` marks protection,
    // complaint and referral records, which are held to a tighter rule.
    'logged_routes' => [
        'households.show' => ['label' => 'Viewed household', 'sensitive' => false],
        'households.edit' => ['label' => 'Opened household for editing', 'sensitive' => false],
        'households.update' => ['label' => 'Updated household', 'sensitive' => false],
        'tokens.card' => ['label' => 'Printed QR card', 'sensitive' => false],
        'tokens.lookup' => ['label' => 'Looked up a QR card', 'sensitive' => false],
        'cash.vouchers.show' => ['label' => 'Viewed voucher', 'sensitive' => false],
        'cash.vouchers.card' => ['label' => 'Printed voucher', 'sensitive' => false],
        'repairs.show' => ['label' => 'Viewed repair request', 'sensitive' => false],
        'damage.show' => ['label' => 'Viewed damage assessment', 'sensitive' => false],
        'fuel.show' => ['label' => 'Viewed LPG enrolment', 'sensitive' => false],
        'review.show' => ['label' => 'Viewed duplicate review', 'sensitive' => false],
        'grievances.show' => ['label' => 'Viewed grievance case', 'sensitive' => true],
        'triage.show' => ['label' => 'Viewed complaint intake', 'sensitive' => true],
        'referrals.show' => ['label' => 'Viewed referral', 'sensitive' => true],
        'access.log.export' => ['label' => 'Exported the access log', 'sensitive' => true, 'export' => true],
    ],

    'rules' => [
        'bulk' => ['threshold' => 25, 'label' => 'Bulk browsing', 'description' => 'more than :threshold different household records within one clock hour'],
        'off_hours' => ['from' => 22, 'to' => 6, 'label' => 'Off-hours access', 'description' => 'personal records opened between :from:00 and :to:00'],
        'sensitive_volume' => ['threshold' => 5, 'label' => 'Sensitive-record volume', 'description' => 'more than :threshold different grievance, complaint or referral records in one day'],
        'export' => ['threshold' => 1, 'label' => 'Export', 'description' => 'the access log was exported'],
    ],

    'retention_days' => 180,   // log rows older than this are pruned by access:review --prune
    'review_window_days' => 2, // access:review looks back this many days (flags are idempotent)
];
