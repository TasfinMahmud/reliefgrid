<?php

/*
|--------------------------------------------------------------------------
| Feature 13 – Damage severity grading
|--------------------------------------------------------------------------
| An assessor records what the photos show on a short checklist; every answer
| adds points, the sum (0–100) gives the grade. The checklist keeps the grade
| explainable; the photos are the evidence and can be sent to the ML service
| (config/ml.php, POST /damage) which may adjust the score from the pictures.
*/

return [
    'points' => [
        'roof_damage_pct' => 30,      // × percentage of the roof damaged
        'wall_damage_pct' => 30,      // × percentage of walls damaged
        'floor' => ['intact' => 0, 'cracked' => 5, 'washed_out' => 10],
        'structure' => ['stable' => 0, 'leaning' => 10, 'collapsing' => 20],
        'water' => ['dry' => 0, 'wet' => 5, 'flooded' => 10],
    ],

    // Added when the shelter stands in a known hazard spot.
    'exposure' => ['none' => 0, 'slope' => 5, 'stream' => 5, 'both' => 10],

    // Score thresholds for the grades (checked from the top).
    'grades' => [
        'destroyed' => 75,
        'major' => 50,
        'moderate' => 25,
        'minor' => 0,
    ],

    // Feature 12 severity set on the linked repair request when an assessment is finalised.
    'repair_severity' => ['minor' => 'minor', 'moderate' => 'moderate', 'major' => 'major', 'destroyed' => 'critical'],

    // Recommended response and materials per grade (shown to the assessor and the warehouse).
    'recommendations' => [
        'minor' => ['action' => 'Repair in place by the household with a small kit.', 'kit' => 'Tarpaulin 4x6m ×1, Rope 30m ×1'],
        'moderate' => ['action' => 'Repair in place by the household with a repair team visit.', 'kit' => 'Tarpaulin 4x6m ×2, Bamboo pole 4m ×6, Rope 30m ×2'],
        'major' => ['action' => 'Partial rebuild by the repair team; family hosted nearby during works.', 'kit' => 'Tarpaulin 4x6m ×3, Bamboo pole 4m ×12, Rope 30m ×3, Sandbag ×20'],
        'destroyed' => ['action' => 'Relocate the family to an evacuation site; full shelter rebuild on a safe plot.', 'kit' => 'Full shelter kit (tarpaulin ×4, bamboo ×20, rope ×4, sandbag ×40)'],
    ],

    'max_photos' => 6,
    'photo_max_kb' => 8192,
];
