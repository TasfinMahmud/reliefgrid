<?php

/*
|--------------------------------------------------------------------------
| Feature 6 – Demand forecasting per distribution point
|--------------------------------------------------------------------------
| The forecast is Holt's linear exponential smoothing over the weekly quantities
| handed over at a point (Feature 3 history), compared with the quantity still
| planned for its households (Feature 2 entitlements) and raised when a hazard
| alert covers the point's block (Feature 14). Everything here is tunable.
*/

return [
    'history_weeks' => 8,          // weeks of handover history fed into the model
    'alpha' => 0.5,                // smoothing of the level (0–1): higher = recent weeks matter more
    'beta' => 0.3,                 // smoothing of the trend (0–1)
    'horizons' => [7, 14, 30],     // choices offered on the screen (days)
    'default_horizon' => 14,

    // Extra demand expected while a hazard alert is active in the point's block (% of the base quantity).
    'alert_uplift_pct' => [
        'advisory' => 5,
        'watch' => 10,
        'warning' => 20,
        'emergency' => 35,
    ],

    // Confidence shown next to a forecast, from the number of weeks with history.
    'confidence' => [
        'high' => 6,   // at least this many weeks with handovers
        'medium' => 3,
    ],
];
