<?php

namespace Database\Seeders\Features;

use App\Models\AssistanceCycle;
use App\Models\DemandForecastRun;
use App\Models\DistributionIssuance;
use App\Models\DistributionIssuanceLine;
use App\Models\DistributionPoint;
use App\Models\DistributionSession;
use App\Models\Entitlement;
use App\Models\HazardAlert;
use App\Models\Household;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\User;
use App\Services\DemandForecastService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Feature 6 – eight weeks of handover history (a closed October cycle distributed
 * weekly at every point, with attendance growing week by week) and a first
 * 14-day forecast. Needs the Feature 3 distribution points and Feature 5 batches;
 * skips quietly when they are absent.
 */
class Feature06ForecastSeeder extends Seeder
{
    public function run(): void
    {
        if (DemandForecastRun::count() > 0 || DistributionPoint::count() === 0 || StockBatch::count() === 0) {
            return;
        }
        $field = User::where('email', 'field@reliefgrid.test')->first();
        $coordinator = User::where('email', 'coordinator@reliefgrid.test')->first();
        if (! $field) {
            return;
        }
        $items = Item::whereIn('code', ['RICE', 'LENTIL', 'OIL', 'SALT'])->get()->keyBy('code');
        if ($items->count() < 4) {
            return;
        }
        // Hazard alerts (Feature 14) raise the forecast of the blocks they cover; seed them first when present.
        if (class_exists(Feature14PreparednessSeeder::class) && class_exists(HazardAlert::class) && HazardAlert::count() === 0) {
            $this->call(Feature14PreparednessSeeder::class);
        }

        // A closed cycle so the history does not touch the entitlements of the current one.
        $october = AssistanceCycle::create([
            'name' => 'October 2026 general food distribution', 'description' => 'Previous monthly food basket (history for forecasting).',
            'starts_on' => now()->subWeeks(9)->toDateString(), 'ends_on' => now()->subWeeks(1)->toDateString(), 'status' => 'closed',
            'created_by' => $coordinator?->id, 'activated_by' => $coordinator?->id, 'activated_at' => now()->subWeeks(9),
            'closed_by' => $coordinator?->id, 'closed_at' => now()->subWeeks(1),
        ]);
        $households = Household::active()->orderBy('id')->get();
        $entitlements = [];
        foreach ($households as $h) {
            $size = (int) $h->household_size;
            $plan = ['RICE' => min(96, 12 * $size), 'LENTIL' => min(12, 1.5 * $size), 'OIL' => $size >= 5 ? 4 : 2, 'SALT' => 1];
            foreach ($plan as $code => $qty) {
                $entitlements[$h->id][$code] = Entitlement::create(['assistance_cycle_id' => $october->id, 'household_id' => $h->id, 'item_id' => $items[$code]->id, 'quantity' => $qty, 'household_size_at_activation' => $size]);
            }
        }
        $october->update(['eligible_household_count' => $households->count()]);

        // Which households collect at which point (blocks without a point go to the nearest one).
        $points = DistributionPoint::with('block')->orderBy('code')->get()->keyBy('code');
        $pointFor = function (Household $h) use ($points): ?DistributionPoint {
            $byBlock = $points->first(fn ($p) => $p->block_id === $h->block_id);

            return $byBlock ?? match ($h->block?->code) {
                'B-01', 'B-02' => $points->get('DP-1'),
                'B-06' => $points->get('DP-5'),
                default => $points->first(),
            };
        };
        $groups = $households->load('block')->groupBy(fn (Household $h) => $pointFor($h)?->id);
        $batchFor = fn (int $warehouseId, string $code) => StockBatch::where('item_id', $items[$code]->id)->where('warehouse_id', $warehouseId)->orderBy('id')->first()
            ?? StockBatch::where('item_id', $items[$code]->id)->orderBy('id')->first();

        // Eight weekly sessions; attendance rises from ~45 % to ~80 % so the trend is visible.
        foreach ($groups as $pointId => $served) {
            $point = $points->firstWhere('id', $pointId);
            if (! $point) {
                continue;
            }
            for ($weeksAgo = 8; $weeksAgo >= 1; $weeksAgo--) {
                if ($point->code === 'DP-5' && $weeksAgo % 2 === 0) {
                    continue; // the hub point distributes every second week
                }
                $day = now()->subWeeks($weeksAgo)->subDays(2)->setTime(9, 0);
                $session = DistributionSession::create([
                    'code' => DistributionSession::nextCode(), 'distribution_point_id' => $point->id, 'assistance_cycle_id' => $october->id,
                    'warehouse_id' => $point->warehouse_id, 'session_date' => $day->toDateString(), 'status' => 'closed',
                    'opened_by' => $field->id, 'opened_at' => $day, 'closed_by' => $field->id, 'closed_at' => $day->copy()->addHours(6),
                    'closing_notes' => 'Weekly collection (October cycle).',
                ]);
                $share = 0.45 + (8 - $weeksAgo) * 0.05;
                foreach ($served->values() as $i => $h) {
                    if ((($i * 7 + $weeksAgo * 3) % 10) / 10 >= $share) {
                        continue; // not every household came this week
                    }
                    $issuance = DistributionIssuance::create([
                        'distribution_session_id' => $session->id, 'household_id' => $h->id, 'token_id' => $h->activeToken?->id,
                        'client_uuid' => (string) Str::uuid(), 'issued_by' => $field->id, 'issued_at' => $day->copy()->addMinutes(10 + $i * 4), 'offline' => $i % 5 === 0,
                    ]);
                    foreach ($entitlements[$h->id] as $code => $entitlement) {
                        $batch = $batchFor($point->warehouse_id, $code);
                        if ($batch) {
                            DistributionIssuanceLine::create(['distribution_issuance_id' => $issuance->id, 'entitlement_id' => $entitlement->id, 'item_id' => $items[$code]->id,
                                'stock_batch_id' => $batch->id, 'quantity' => $entitlement->quantity]);
                        }
                    }
                }
            }
        }

        app(DemandForecastService::class)->generate((int) config('forecast.default_horizon'), $coordinator, null, 'First forecast after the October cycle');
    }
}
