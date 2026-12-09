<?php

/*
|--------------------------------------------------------------------------
| Feature 4 – Duplicate and anomaly detection
|--------------------------------------------------------------------------
| Every rule adds points to a pair of households; the sum (capped at 100) is the
| duplicate score. Pairs at or above `threshold` are flagged for human review.
| Nothing is deactivated automatically – a reviewer always decides.
*/

return [
    // Points per matching signal.
    'points' => [
        'phone' => 40,          // same phone number (digits compared, country code ignored)
        'name' => 35,           // scaled by name similarity between `name_floor` and 1.0
        'shelter' => 20,        // same shelter number
        'block' => 5,           // same block
        'age' => 5,             // head of household age within `age_tolerance` years
        'size' => 5,            // same household size
    ],

    // Name similarity (Jaro–Winkler, 0–1) below this floor earns no points.
    'name_floor' => 0.80,
    'age_tolerance' => 3,

    // Minimum score for a pair to become a review flag, and the "very likely" band.
    'threshold' => 55,
    'very_likely' => 80,

    // Anomaly rules: implausible values that deserve a second look.
    'anomaly' => [
        'max_household_size' => 15,
        'min_head_age' => 16,
        'max_head_age' => 95,
        'shared_phone_households' => 3,   // a phone used by this many active households
        'shared_shelter_households' => 3, // a shelter number used by this many active households in one block
    ],

    // Spelling variants that are collapsed before names are compared.
    'name_aliases' => [
        'mohammad' => 'md', 'muhammad' => 'md', 'mohammed' => 'md', 'mohamed' => 'md', 'mohd' => 'md', 'md.' => 'md',
        'abdul' => 'abd', 'abdur' => 'abd', 'abdus' => 'abd',
        'begam' => 'begum', 'khatoon' => 'khatun', 'katun' => 'khatun', 'akhter' => 'akter', 'akther' => 'akter',
        'hossen' => 'hossain', 'hosain' => 'hossain', 'hussain' => 'hossain', 'husain' => 'hossain',
        'ahmad' => 'ahmed', 'rahaman' => 'rahman', 'nur' => 'noor', 'kabir' => 'kabir',
    ],
];
