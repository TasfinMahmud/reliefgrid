<?php

/*
|--------------------------------------------------------------------------
| Feature 18 – Reforestation tracking
|--------------------------------------------------------------------------
*/

return [
    'survival_threshold_pct' => 60,   // a survey below this flags the plot for replanting
    'good_survival_pct' => 75,        // at or above: counts as established for the vegetation hint
    'survey_interval_days' => 90,     // a planted plot without a survey for this long needs one
    'establishment_days' => 180,      // a good survey this long after the first planting marks the plot established
    'seedlings_per_hectare' => 1100,  // used to compare plantings with the plot area
    'purposes' => [
        'slope_stabilisation' => 'Slope stabilisation',
        'woodlot' => 'Fuelwood woodlot',
        'agroforestry' => 'Agroforestry / home garden',
        'shade' => 'Shade and shelter belt',
        'nursery' => 'Nursery',
    ],
    'issues' => [
        'grazing' => 'Grazing animals',
        'drought' => 'Drought / no watering',
        'landslide' => 'Landslide / erosion',
        'cutting' => 'Cut for fuel',
        'pests' => 'Pests / disease',
        'flooding' => 'Flooding',
    ],
    'actions' => [
        'none' => 'No action needed',
        'replant' => 'Replant the gaps',
        'fence' => 'Fence / protect from grazing',
        'water' => 'Watering rota',
        'weed' => 'Weeding and mulching',
    ],
];
