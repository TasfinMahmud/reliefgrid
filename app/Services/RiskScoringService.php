<?php

namespace App\Services;

use App\Enums\HazardType;
use App\Enums\RiskTier;
use App\Models\Block;
use App\Models\BlockRiskProfile;
use App\Models\BlockRiskScore;
use App\Models\EvacuationSite;
use App\Models\Incident;
use App\Models\Item;
use App\Models\RainfallReading;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 15 – Risk scoring by block.
 *
 * A transparent rule-based score (see config/risk.php): each factor adds points up to
 * a maximum, so every score can be explained driver by driver. Inputs are the block's
 * terrain profile, the recent rainfall readings and the Feature 14 incident history.
 * The tier comes from the higher of the flood and landslide scores and is used to
 * order pre-positioning and the Feature 12 repair queue.
 */
class RiskScoringService
{
    // ------------------------------------------------------------------
    // Inputs
    // ------------------------------------------------------------------

    /** Everything the score needs for one block at one moment. */
    public function inputs(Block $block, ?Carbon $at = null): array
    {
        $at ??= now();
        $profile = BlockRiskProfile::where('block_id', $block->id)->first();
        $window = (int) config('risk.rain_window_days');
        $since = $at->copy()->subMonths((int) config('risk.history_months'));

        $rain = RainfallReading::where('block_id', $block->id)
            ->whereDate('reading_date', '<=', $at->toDateString())
            ->whereDate('reading_date', '>', $at->copy()->subDays($window)->toDateString())
            ->sum('rainfall_mm');

        $history = fn (HazardType $type) => Incident::where('block_id', $block->id)
            ->where('hazard_type', $type->value)
            ->whereBetween('occurred_at', [$since, $at])->count();

        return [
            'rain_mm' => round((float) $rain, 1),
            'rain_window_days' => $window,
            'slope_degrees' => $profile ? (float) $profile->slope_degrees : null,
            'height_above_stream_m' => $profile?->height_above_stream_m !== null ? (float) $profile->height_above_stream_m : null,
            'distance_to_stream_m' => $profile?->distance_to_stream_m,
            'drainage' => $profile?->drainage,
            'vegetation_cover' => $profile?->vegetation_cover,
            'landslide_incidents' => $history(HazardType::Landslide),
            'flood_incidents' => $history(HazardType::Flood),
            'history_months' => (int) config('risk.history_months'),
            'has_profile' => $profile !== null,
        ];
    }

    // ------------------------------------------------------------------
    // Scoring (pure function of the inputs)
    // ------------------------------------------------------------------

    /**
     * @return array{flood: float, landslide: float, overall: float, tier: RiskTier, drivers: array<int, array>}
     */
    public function score(array $in): array
    {
        $c = config('risk');
        $drivers = [];
        $add = function (string $hazard, string $factor, string $value, float $points, float $max) use (&$drivers) {
            $drivers[] = ['hazard' => $hazard, 'factor' => $factor, 'value' => $value, 'points' => round($points, 1), 'max' => $max];

            return $points;
        };
        $rainText = $in['rain_mm'].' mm in the last '.$in['rain_window_days'].' days';
        $rainShare = min(1, $in['rain_mm'] / max(1, $c['rain_saturation_mm']));

        // Landslide
        $l = 0;
        $l += $add('landslide', 'Rainfall', $rainText, $rainShare * $c['landslide']['rainfall'], $c['landslide']['rainfall']);
        $slope = $in['slope_degrees'];
        $slopeShare = $slope === null ? 0 : min(1, max(0, ($slope - $c['landslide']['slope_min']) / ($c['landslide']['slope_max'] - $c['landslide']['slope_min'])));
        $l += $add('landslide', 'Slope', $slope === null ? 'not surveyed' : $this->n($slope).'°', $slopeShare * $c['landslide']['slope'], $c['landslide']['slope']);
        $veg = $in['vegetation_cover'];
        $l += $add('landslide', 'Vegetation cover', $veg ?? 'not surveyed', (float) ($c['landslide']['vegetation'][$veg] ?? 0), max($c['landslide']['vegetation']));
        $l += $add('landslide', 'Landslide history', $in['landslide_incidents'].' incident(s) in '.$in['history_months'].' months',
            min($c['landslide']['history'], $in['landslide_incidents'] * $c['points_per_incident']), $c['landslide']['history']);

        // Flood
        $f = 0;
        $f += $add('flood', 'Rainfall', $rainText, $rainShare * $c['flood']['rainfall'], $c['flood']['rainfall']);
        $height = $in['height_above_stream_m'];
        $f += $add('flood', 'Low-lying ground', $height === null ? 'not surveyed' : $this->n($height).' m above the stream',
            $height === null ? 0 : $this->band($height, $c['flood']['low_lying']), max($c['flood']['low_lying']));
        $distance = $in['distance_to_stream_m'];
        $f += $add('flood', 'Distance to stream', $distance === null ? 'not surveyed' : $distance.' m',
            $distance === null ? 0 : $this->band($distance, $c['flood']['near_stream']), max($c['flood']['near_stream']));
        $drain = $in['drainage'];
        $f += $add('flood', 'Drainage', $drain ?? 'not surveyed', (float) ($c['flood']['drainage'][$drain] ?? 0), max($c['flood']['drainage']));
        $f += $add('flood', 'Flood history', $in['flood_incidents'].' incident(s) in '.$in['history_months'].' months',
            min($c['flood']['history'], $in['flood_incidents'] * $c['points_per_incident']), $c['flood']['history']);

        $l = round(min(100, $l), 1);
        $f = round(min(100, $f), 1);
        $overall = max($l, $f);

        return ['flood' => $f, 'landslide' => $l, 'overall' => $overall, 'tier' => RiskTier::fromScore($overall), 'drivers' => $drivers];
    }

    // ------------------------------------------------------------------
    // Computing and storing
    // ------------------------------------------------------------------

    public function compute(Block $block, ?User $actor = null, ?Carbon $at = null): BlockRiskScore
    {
        $at ??= now();
        $inputs = $this->inputs($block, $at);
        $result = $this->score($inputs);

        return BlockRiskScore::create([
            'block_id' => $block->id,
            'flood_score' => $result['flood'],
            'landslide_score' => $result['landslide'],
            'overall_score' => $result['overall'],
            'tier' => $result['tier'],
            'drivers' => $result['drivers'],
            'inputs' => $inputs,
            'computed_at' => $at,
            'computed_by' => $actor?->id,
        ]);
    }

    /** @return Collection<int, BlockRiskScore> */
    public function computeAll(?User $actor = null, ?Carbon $at = null): Collection
    {
        return Block::orderBy('code')->get()->map(fn (Block $block) => $this->compute($block, $actor, $at));
    }

    /** @param array{slope_degrees:float|string, height_above_stream_m?:mixed, distance_to_stream_m?:mixed, drainage:string, vegetation_cover:string, notes?:?string} $data */
    public function updateProfile(Block $block, array $data, User $actor): BlockRiskScore
    {
        BlockRiskProfile::updateOrCreate(['block_id' => $block->id], [
            'slope_degrees' => $data['slope_degrees'],
            'height_above_stream_m' => $data['height_above_stream_m'] ?? null,
            'distance_to_stream_m' => $data['distance_to_stream_m'] ?? null,
            'drainage' => $data['drainage'],
            'vegetation_cover' => $data['vegetation_cover'],
            'notes' => $data['notes'] ?? null,
            'updated_by' => $actor->id,
        ]);

        return $this->compute($block, $actor);
    }

    /**
     * Record (or correct) the rainfall of several blocks for one day, then rescore them.
     *
     * @param  array<int|string, float|string|null>  $readings  block_id => mm (empty = no reading)
     * @return int number of readings saved
     */
    public function recordRainfall(string $date, array $readings, User $actor, string $source = 'gauge'): int
    {
        $saved = 0;
        foreach ($readings as $blockId => $mm) {
            if ($mm === null || $mm === '') {
                continue;
            }
            $block = Block::find($blockId);
            if (! $block) {
                continue;
            }
            // one reading per block and day: re-entering a day corrects it
            $reading = RainfallReading::where('block_id', $block->id)->whereDate('reading_date', $date)->first()
                ?? new RainfallReading(['block_id' => $block->id, 'reading_date' => $date]);
            $reading->fill(['rainfall_mm' => round((float) $mm, 1), 'source' => $source, 'recorded_by' => $actor->id])->save();
            $this->compute($block, $actor);
            $saved++;
        }

        return $saved;
    }

    /** @return Collection<int, BlockRiskScore> latest score per block, highest risk first */
    public function current(): Collection
    {
        return BlockRiskScore::with('block')->latestPerBlock()->get()
            ->sortByDesc(fn (BlockRiskScore $s) => [$s->tier->rank(), (float) $s->overall_score])->values();
    }

    // ------------------------------------------------------------------
    // Using the tier: pre-positioning and repairs
    // ------------------------------------------------------------------

    /** Blocks in priority order with what to pre-position there. */
    public function prepositioning(): Collection
    {
        $hasSites = class_exists(EvacuationSite::class) && Schema::hasTable('evacuation_sites');
        $items = Item::whereIn('code', ['TARP', 'ROPE', 'BAMBOO', 'SANDBAG'])->pluck('name', 'code');

        return $this->current()->map(function (BlockRiskScore $score) use ($hasSites, $items) {
            $suggest = $score->mainHazard() === 'landslide'
                ? collect(['TARP', 'ROPE', 'BAMBOO'])
                : collect(['SANDBAG', 'TARP']);

            return [
                'score' => $score,
                'block' => $score->block,
                'households' => $score->block->households()->count(),
                'free_evacuation_places' => $hasSites
                    ? (int) EvacuationSite::where('block_id', $score->block_id)->where('is_open', true)->get()->sum(fn ($s) => $s->availableCapacity())
                    : null,
                'items' => $score->tier->rank() >= RiskTier::High->rank() ? $suggest->map(fn ($code) => $items[$code] ?? null)->filter()->values() : collect(),
            ];
        });
    }

    /**
     * Open shelter repair requests (Feature 12) ordered by the block's risk tier, then severity.
     * Returns null when Feature 12 is not installed.
     */
    public function repairQueue(): ?Collection
    {
        $class = 'App\\Models\\ShelterRepairRequest';
        if (! class_exists($class) || ! Schema::hasTable('shelter_repair_requests')) {
            return null;
        }
        $scores = $this->current()->keyBy('block_id');
        $severity = ['critical' => 4, 'major' => 3, 'moderate' => 2, 'minor' => 1];

        return $class::with(['household', 'block'])
            ->whereNotIn('status', ['completed', 'rejected'])
            ->get()
            ->map(fn ($request) => ['request' => $request, 'score' => $scores[$request->block_id] ?? null])
            ->sortByDesc(fn ($row) => [
                $row['score']?->tier->rank() ?? 0,
                $severity[$row['request']->severity] ?? 0,
                -$row['request']->created_at->timestamp,
            ])->values();
    }

    private function band(float $value, array $bands): float
    {
        ksort($bands);
        foreach ($bands as $limit => $points) {
            if ($value < $limit) {
                return (float) $points;
            }
        }

        return 0.0;
    }

    private function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
