<?php

/*
| Feature 15 – Risk scoring by block.
|
| A transparent, rule-based score (0–100) for flood and for landslide. Every
| factor contributes a number of points up to its maximum; the drivers screen
| shows exactly how many points each factor added. Change the numbers here to
| recalibrate – no code changes are needed.
*/

return [
    // Rainfall: total of the last N days of readings; this many mm gives the full points.
    'rain_window_days' => 3,
    'rain_saturation_mm' => 150,

    // Incident history from Feature 14: incidents of the same hazard in the block within N months.
    'history_months' => 24,
    'points_per_incident' => 7,

    'landslide' => [
        'rainfall' => 35,
        'slope' => 30,           // linear from slope_min to slope_max degrees
        'slope_min' => 5,
        'slope_max' => 35,
        'vegetation' => ['sparse' => 15, 'moderate' => 7, 'dense' => 0],
        'history' => 20,
    ],

    'flood' => [
        'rainfall' => 35,
        // height of the block above the nearest stream (m) => points
        'low_lying' => [2 => 20, 5 => 12, 10 => 5],
        // distance to the nearest stream (m) => points
        'near_stream' => [100 => 15, 300 => 8],
        'drainage' => ['poor' => 10, 'fair' => 5, 'good' => 0],
        'history' => 20,
    ],

    // Tier from the higher of the two scores.
    'tiers' => ['severe' => 70, 'high' => 50, 'moderate' => 30],
];
