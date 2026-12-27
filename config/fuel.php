<?php

/*
|--------------------------------------------------------------------------
| Feature 17 – Clean fuel (LPG) distribution tracking
|--------------------------------------------------------------------------
| Households enrolled in the LPG programme receive a starter kit (cylinder,
| stove, regulator and hose) and then one refill per interval that depends on
| the household size. Refills much earlier than the interval are flagged
| (possible resale), households far past it are overdue (possibly back to
| firewood). Numbers here are the programme's rules; change them in one place.
*/

return [
    'item_code' => 'LPG',                   // the Feature 5 catalogue item issued at every refill
    'cylinder_size_kg' => 12,

    // Refill interval in days by household size (first band whose max covers the size wins).
    'refill_intervals' => [
        ['max_size' => 3, 'days' => 45],
        ['max_size' => 6, 'days' => 30],
        ['max_size' => 99, 'days' => 21],
    ],

    'early_refill_ratio' => 0.8,            // refill before 80 % of the interval → "early", reason required
    'overdue_ratio' => 1.5,                 // no refill after 150 % of the interval → "overdue"
    'due_soon_days' => 5,                   // shown as "due this week"
    'safety_check_days' => 180,             // stove and hose inspection interval
    'max_early_refills_before_review' => 2, // households with more early refills are listed for review

    'starter_kit' => ['LPG cylinder 12 kg ×1 (filled)', 'Two-burner stove ×1', 'Regulator and hose ×1', 'Safety leaflet (Bangla / Burmese)'],
];
