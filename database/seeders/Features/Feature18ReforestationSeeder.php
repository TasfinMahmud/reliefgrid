<?php

namespace Database\Seeders\Features;

use App\Models\Block;
use App\Models\Partner;
use App\Models\ReforestationPlot;
use App\Models\User;
use App\Services\ReforestationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 18 – seven demo plots: slopes above shelters, woodlots and garden clusters, with
 * planting rounds and survival surveys that show one plot to replant, one overdue for a
 * survey, one established and one still only planned.
 */
class Feature18ReforestationSeeder extends Seeder
{
    public function run(): void
    {
        if (ReforestationPlot::count() > 0) {
            return;
        }
        $field = User::where('email', 'field@reliefgrid.test')->first() ?? User::first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first() ?? $field;
        $blocks = Block::orderBy('code')->get()->keyBy('code');
        if (! $field || $blocks->isEmpty()) {
            return;
        }
        $partner = class_exists(Partner::class) && Schema::hasTable('partners') ? Partner::query()->where('type', 'ngo')->first() : null;
        $service = app(ReforestationService::class);

        // block, name, purpose, area ha, target, managed by, plantings [[days ago, species, seedlings, source, people]], surveys [[days ago, sampled, alive, height, issues, notes]]
        $plots = [
            ['B-01', 'Slope above shelter row C', 'slope_stabilisation', 1.20, 1300, 'Block committee B-01',
                [[240, 'Vetiver grass', 900, 'Camp nursery', 24], [225, 'Acacia auriculiformis', 350, 'Camp nursery', 18]],
                [[150, 200, 170, 45, [], 'Good take after the rains.'], [40, 200, 164, 110, [], 'Vetiver rows holding the cut slope.']]],
            ['B-06', 'Ridge top clay slope', 'slope_stabilisation', 2.40, 2600, 'Block committee B-06',
                [[200, 'Vetiver grass', 1500, 'Camp nursery', 30], [190, 'Bamboo', 400, 'Forest department', 12], [8, 'Vetiver grass', 300, 'Camp nursery', 15]],
                [[120, 150, 105, 30, ['drought'], 'Dry weeks after planting.'], [20, 150, 78, 38, ['grazing', 'drought'], 'Goats got through the fence on the east side.']]],
            ['B-02', 'Woodlot behind the school', 'woodlot', 0.80, 900, 'Youth group',
                [[300, 'Acacia auriculiformis', 800, 'Forest department', 20]],
                [[210, 120, 102, 60, [], null], [95, 120, 98, 140, ['pests'], 'Some leaf damage, trees growing well.']]],
            ['B-04', 'Market road shade belt', 'shade', 0.35, 400, 'Market committee',
                [[160, 'Neem', 150, 'Camp nursery', 8], [160, 'Mango', 60, 'Partner nursery', 8]],
                [[75, 60, 51, 55, [], null]]],
            ['B-03', 'Canal-side home gardens', 'agroforestry', 0.60, 700, 'Women\'s garden group',
                [[130, 'Moringa', 300, 'Camp nursery', 35], [120, 'Papaya', 200, 'Camp nursery', 35]],
                [[70, 100, 71, 50, ['flooding'], 'Low corner flooded twice.']]],
            ['B-05', 'Stream bank strip', 'slope_stabilisation', 0.50, 600, 'Block committee B-05',
                [[110, 'Bamboo', 250, 'Forest department', 10]],
                []],
            ['B-02', 'New terrace nursery', 'nursery', 0.15, null, 'Youth group', [], []],
        ];

        foreach ($plots as [$code, $name, $purpose, $area, $target, $managedBy, $plantings, $surveys]) {
            $block = $blocks->get($code);
            if (! $block) {
                continue;
            }
            $plot = $service->createPlot([
                'block_id' => $block->id, 'name' => $name, 'purpose' => $purpose, 'area_ha' => $area, 'target_seedlings' => $target,
                'managed_by' => $managedBy, 'partner_id' => $purpose === 'woodlot' ? $partner?->id : null,
                'latitude' => $block->latitude ? round($block->latitude + 0.0011, 7) : null,
                'longitude' => $block->longitude ? round($block->longitude - 0.0008, 7) : null,
                'notes' => $purpose === 'slope_stabilisation' ? 'Planted to hold the slope above the shelters; vetiver rows along the contour.' : null,
            ], $coordinator);
            foreach ($plantings as [$ago, $species, $seedlings, $source, $people]) {
                $service->recordPlanting($plot, ['planted_on' => now()->subDays($ago)->toDateString(), 'species' => $species, 'seedlings' => $seedlings, 'source' => $source, 'participants' => $people], $field);
            }
            foreach ($surveys as [$ago, $sampled, $alive, $height, $issues, $notes]) {
                $service->recordSurvey($plot->fresh(), ['surveyed_on' => now()->subDays($ago)->toDateString(), 'sampled' => $sampled, 'alive' => $alive, 'avg_height_cm' => $height, 'issues' => $issues, 'notes' => $notes], $field);
            }
        }
    }
}
