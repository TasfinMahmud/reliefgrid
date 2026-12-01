<?php

namespace Database\Seeders\Features;

use App\Models\Block;
use App\Models\BlockRiskProfile;
use App\Models\BlockRiskScore;
use App\Models\RainfallReading;
use App\Models\User;
use App\Services\RiskScoringService;
use Illuminate\Database\Seeder;

/**
 * Feature 15 – terrain surveys for the demo blocks, ten days of rainfall ending
 * in a late-season storm, and a score history (a week ago and today).
 */
class Feature15RiskSeeder extends Seeder
{
    public function run(): void
    {
        if (BlockRiskScore::count() > 0) {
            return;
        }
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $blocks = Block::orderBy('code')->get()->keyBy('code');
        if ($blocks->isEmpty()) {
            return;
        }

        // slope °, height above stream m, distance to stream m, drainage, vegetation, notes
        $terrain = [
            'B-01' => [28, 25, 600, 'fair', 'sparse', 'Terraced hillside, cut slopes behind shelters.'],
            'B-02' => [22, 18, 450, 'fair', 'moderate', 'Moderate slopes, some retaining walls built in 2025.'],
            'B-03' => [5, 1.5, 70, 'poor', 'dense', 'Along the canal; flooded in the last two monsoons.'],
            'B-04' => [8, 9, 350, 'good', 'moderate', 'Market road area, paved drains.'],
            'B-05' => [4, 3, 160, 'fair', 'dense', 'Valley floor near the stream.'],
            'B-06' => [34, 40, 900, 'good', 'sparse', 'Ridge top, steep clay slopes, little vegetation.'],
        ];
        foreach ($terrain as $code => [$slope, $height, $distance, $drainage, $vegetation, $notes]) {
            if ($block = $blocks->get($code)) {
                BlockRiskProfile::create(['block_id' => $block->id, 'slope_degrees' => $slope, 'height_above_stream_m' => $height, 'distance_to_stream_m' => $distance,
                    'drainage' => $drainage, 'vegetation_cover' => $vegetation, 'notes' => $notes, 'updated_by' => $field?->id]);
            }
        }

        // Daily rainfall (mm), oldest first: dry week, then a storm over the last three days.
        $hills = [0, 2, 0, 5, 0, 0, 12, 48, 61, 34];
        $lowland = [0, 3, 0, 4, 0, 1, 15, 52, 70, 41];
        foreach ($blocks as $code => $block) {
            $series = in_array($code, ['B-03', 'B-05'], true) ? $lowland : $hills;
            foreach ($series as $i => $mm) {
                RainfallReading::create(['block_id' => $block->id, 'reading_date' => now()->subDays(9 - $i)->toDateString(),
                    'rainfall_mm' => $mm, 'source' => 'gauge', 'recorded_by' => $field?->id]);
            }
        }

        $service = app(RiskScoringService::class);
        $service->computeAll(null, now()->subDays(7)->setTime(8, 0)); // last week, before the storm
        $service->computeAll($field);                                 // today
    }
}
