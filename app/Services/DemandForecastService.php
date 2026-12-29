<?php

namespace App\Services;

use App\Models\DemandForecastLine;
use App\Models\DemandForecastRun;
use App\Models\DistributionIssuance;
use App\Models\DistributionIssuanceLine;
use App\Models\DistributionPoint;
use App\Models\Entitlement;
use App\Models\HazardAlert;
use App\Models\Household;
use App\Models\Item;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\MlService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 6 – Demand forecasting per distribution point.
 *
 * For every active point and item: the weekly quantities handed over there (Feature 3)
 * are smoothed with Holt's linear method to project the next weeks; the quantity still
 * planned for the point's households (Feature 2 entitlements) is a floor; an active
 * hazard alert in the block (Feature 14) adds an uplift; the result is compared with
 * the stock of the point's warehouse (Feature 5) to show what must be pre-positioned.
 * Every number is explained by its drivers. When an ML service is configured
 * (config/ml.php) the smoothing is delegated to it and the local method is the fallback.
 */
class DemandForecastService
{
    // ------------------------------------------------------------------
    // Inputs
    // ------------------------------------------------------------------

    /**
     * Weekly handovers of one item at one point, oldest week first.
     *
     * @return array<int, array{week: string, qty: float}>
     */
    public function history(DistributionPoint $point, Item $item, ?Carbon $until = null, ?int $weeks = null): array
    {
        $until ??= now();
        $weeks ??= (int) config('forecast.history_weeks');
        $start = $until->copy()->subWeeks($weeks);

        $totals = DistributionIssuanceLine::query()
            ->join('distribution_issuances as i', 'i.id', '=', 'distribution_issuance_lines.distribution_issuance_id')
            ->join('distribution_sessions as s', 's.id', '=', 'i.distribution_session_id')
            ->where('s.distribution_point_id', $point->id)
            ->where('distribution_issuance_lines.item_id', $item->id)
            ->where('i.issued_at', '>', $start)->where('i.issued_at', '<=', $until)
            ->get(['i.issued_at', 'distribution_issuance_lines.quantity']);

        $series = [];
        for ($k = $weeks - 1; $k >= 0; $k--) {
            $weekEnd = $until->copy()->subWeeks($k);
            $weekStart = $weekEnd->copy()->subWeek();
            $qty = $totals->filter(fn ($row) => Carbon::parse($row->issued_at)->gt($weekStart) && Carbon::parse($row->issued_at)->lte($weekEnd))->sum('quantity');
            $series[] = ['week' => $weekStart->copy()->addDay()->toDateString(), 'qty' => round((float) $qty, 2)];
        }

        return $series;
    }

    /**
     * Households served by a point: those living in its block plus anyone who collected there before.
     *
     * @return Collection<int, int>
     */
    public function catchment(DistributionPoint $point): Collection
    {
        $ids = Household::active()->where('block_id', $point->block_id)->pluck('id');
        $served = DistributionIssuance::query()
            ->join('distribution_sessions as s', 's.id', '=', 'distribution_issuances.distribution_session_id')
            ->where('s.distribution_point_id', $point->id)->distinct()->pluck('distribution_issuances.household_id');

        return $ids->merge($served)->unique()->values();
    }

    /** Entitled quantity of the catchment that has not been collected yet (active cycles). */
    public function planned(DistributionPoint $point, Item $item, ?Collection $catchment = null): float
    {
        if (! Schema::hasTable('entitlements')) {
            return 0.0;
        }
        $catchment ??= $this->catchment($point);
        $entitlements = Entitlement::query()
            ->join('assistance_cycles as c', 'c.id', '=', 'entitlements.assistance_cycle_id')
            ->where('c.status', 'active')->where('entitlements.item_id', $item->id)
            ->whereIn('entitlements.household_id', $catchment)
            ->get(['entitlements.id', 'entitlements.quantity']);
        if ($entitlements->isEmpty()) {
            return 0.0;
        }
        $issued = DistributionIssuanceLine::whereIn('entitlement_id', $entitlements->pluck('id'))
            ->selectRaw('entitlement_id, SUM(quantity) as total')->groupBy('entitlement_id')->pluck('total', 'entitlement_id');

        return round($entitlements->sum(fn ($e) => max(0, (float) $e->quantity - (float) ($issued[$e->id] ?? 0))), 2);
    }

    /** Uplift (%) from the most severe hazard alert currently active in the point's block. */
    public function uplift(DistributionPoint $point): array
    {
        if (! class_exists(HazardAlert::class) || ! Schema::hasTable('hazard_alerts')) {
            return ['pct' => 0.0, 'alert' => null];
        }
        $alert = HazardAlert::currentlyActive()->whereHas('blocks', fn ($q) => $q->where('blocks.id', $point->block_id))->get()
            ->sortByDesc(fn (HazardAlert $a) => $a->severity->rank())->first();
        if (! $alert) {
            return ['pct' => 0.0, 'alert' => null];
        }

        return ['pct' => (float) (config('forecast.alert_uplift_pct')[$alert->severity->value] ?? 0), 'alert' => $alert];
    }

    /** Usable stock of the item in the point's warehouse (unexpired batches with a positive balance). */
    public function stock(DistributionPoint $point, Item $item): float
    {
        if (! $point->warehouse_id) {
            return 0.0;
        }
        if (class_exists(DistributionService::class)) {
            return round(app(DistributionService::class)->availableStock($point->warehouse_id, $item->id), 2);
        }

        return round((float) StockMovement::where('warehouse_id', $point->warehouse_id)->where('item_id', $item->id)->sum('quantity'), 2);
    }

    // ------------------------------------------------------------------
    // The model (pure function of a series)
    // ------------------------------------------------------------------

    /**
     * Holt's linear exponential smoothing. Leading weeks before the first handover are
     * ignored so a point that opened recently is not dragged down by empty weeks.
     *
     * @param  float[]  $values  oldest first
     * @return array{level: float, trend: float, forecast: float, weeks: int}
     */
    public function smooth(array $values, float $horizonWeeks, ?float $alpha = null, ?float $beta = null): array
    {
        $alpha ??= (float) config('forecast.alpha');
        $beta ??= (float) config('forecast.beta');
        $first = null;
        foreach ($values as $i => $v) {
            if ($v > 0) {
                $first = $i;
                break;
            }
        }
        if ($first === null) {
            return ['level' => 0.0, 'trend' => 0.0, 'forecast' => 0.0, 'weeks' => 0];
        }
        $y = array_values(array_slice($values, $first));
        $level = (float) $y[0];
        $trend = count($y) > 1 ? (float) $y[1] - (float) $y[0] : 0.0;
        for ($t = 1; $t < count($y); $t++) {
            $previous = $level;
            $level = $alpha * $y[$t] + (1 - $alpha) * ($level + $trend);
            $trend = $beta * ($level - $previous) + (1 - $beta) * $trend;
        }
        // Average weekly rate over the horizon (trend applied to the middle of the horizon) × weeks.
        $forecast = max(0, $level + $trend * ($horizonWeeks + 1) / 2) * $horizonWeeks;

        return ['level' => round(max(0, $level), 2), 'trend' => round($trend, 2), 'forecast' => round($forecast, 2), 'weeks' => count(array_filter($y, fn ($v) => $v > 0))];
    }

    /**
     * Smooth many series at once: through the ML service when configured, else locally.
     *
     * @param  array<string, float[]>  $series  key => values
     * @return array{results: array<string, array>, method: string}
     */
    public function smoothMany(array $series, float $horizonWeeks): array
    {
        $url = MlService::url();
        if ($url && $series !== []) {
            try {
                $payload = ['horizon_weeks' => $horizonWeeks, 'series' => array_map(fn ($key, $values) => ['key' => $key, 'values' => $values], array_keys($series), $series)];
                $response = Http::timeout((int) config('ml.timeout', 5))->post(rtrim($url, '/').'/forecast', $payload)->throw()->json('results');
                if (is_array($response)) {
                    $results = [];
                    foreach ($response as $r) {
                        $results[$r['key']] = ['level' => round((float) $r['level'], 2), 'trend' => round((float) $r['trend'], 2), 'forecast' => round(max(0, (float) $r['forecast']), 2),
                            'weeks' => count(array_filter($series[$r['key']] ?? [], fn ($v) => $v > 0)),
                            'note' => isset($r['note']) && is_string($r['note']) ? mb_substr($r['note'], 0, 300) : null];   // how the service forecast this series
                    }
                    if (count($results) === count($series)) {
                        return ['results' => $results, 'method' => 'ml-service'];
                    }
                }
            } catch (\Throwable $e) {
                MlService::failed($e);
                Log::warning('Demand forecast: ML service unavailable, using local smoothing.', ['error' => $e->getMessage()]);
            }
        }

        return ['results' => array_map(fn ($values) => $this->smooth($values, $horizonWeeks), $series), 'method' => 'holt'];
    }

    // ------------------------------------------------------------------
    // Generating a run
    // ------------------------------------------------------------------

    public function generate(int $horizonDays, ?User $actor = null, ?Carbon $now = null, ?string $notes = null): DemandForecastRun
    {
        $now ??= now();
        $horizonWeeks = $horizonDays / 7;
        $points = DistributionPoint::active()->with(['block', 'warehouse'])->orderBy('code')->get();
        $items = Item::where('is_active', true)->orderBy('name')->get();

        // 1. Collect every (point, item) that has history or planned entitlements.
        $rows = [];
        $series = [];
        foreach ($points as $point) {
            $catchment = $this->catchment($point);
            $uplift = $this->uplift($point);
            foreach ($items as $item) {
                $history = $this->history($point, $item, $now);
                $planned = $this->planned($point, $item, $catchment);
                if ($planned <= 0 && array_sum(array_column($history, 'qty')) <= 0) {
                    continue;
                }
                $key = $point->id.':'.$item->id;
                $series[$key] = array_column($history, 'qty');
                $rows[$key] = compact('point', 'item', 'history', 'planned', 'uplift') + ['households' => $catchment->count()];
            }
        }

        // 2. Smooth all series (ML service or local).
        $smoothed = $this->smoothMany($series, $horizonWeeks);

        // 3. Store the run.
        return DB::transaction(function () use ($rows, $smoothed, $horizonDays, $horizonWeeks, $actor, $now, $notes, $points) {
            $run = DemandForecastRun::create([
                'code' => DemandForecastRun::nextCode(), 'horizon_days' => $horizonDays, 'method' => $smoothed['method'],
                'generated_by' => $actor?->id, 'generated_at' => $now, 'summary' => [], 'notes' => $notes,
            ]);
            $shortfalls = 0;
            $itemIds = [];
            foreach ($rows as $key => $row) {
                $model = $smoothed['results'][$key];
                $forecast = $model['forecast'];
                $base = max($forecast, $row['planned']);
                $recommended = round($base * (1 + $row['uplift']['pct'] / 100), 2);
                $stock = $this->stock($row['point'], $row['item']);
                $shortfall = round(max(0, $recommended - $stock), 2);
                $shortfalls += $shortfall > 0 ? 1 : 0;
                $itemIds[$row['item']->id] = true;

                $drivers = [
                    ['driver' => 'Handover history', 'detail' => $model['weeks'] > 0
                        ? sprintf('%s %s/week on average over the last %d week(s) with handovers, trend %+.1f/week → %s %s for %d days',
                            $this->n($model['level']), $row['item']->unit, $model['weeks'], $model['trend'], $this->n($forecast), $row['item']->unit, $horizonDays)
                        : 'No handovers of this item at this point yet'],
                    ['driver' => 'Planned entitlements', 'detail' => sprintf('%s %s still to be collected by the %d household(s) served here', $this->n($row['planned']), $row['item']->unit, $row['households'])],
                ];
                if (! empty($model['note'])) {
                    array_splice($drivers, 1, 0, [['driver' => 'Forecast model', 'detail' => 'ML service – '.$model['note']]]);
                }
                if ($row['uplift']['pct'] > 0) {
                    $drivers[] = ['driver' => 'Hazard alert', 'detail' => sprintf('%s alert "%s" in %s: +%s%%', $row['uplift']['alert']->severity->label(), $row['uplift']['alert']->title, $row['point']->block?->code, $this->n($row['uplift']['pct']))];
                }
                $drivers[] = ['driver' => 'Recommended', 'detail' => sprintf('the larger of history (%s) and plan (%s)%s = %s %s',
                    $this->n($forecast), $this->n($row['planned']), $row['uplift']['pct'] > 0 ? ' + '.$this->n($row['uplift']['pct']).'% uplift' : '', $this->n($recommended), $row['item']->unit)];
                $drivers[] = ['driver' => 'Stock', 'detail' => sprintf('%s %s usable in %s → %s', $this->n($stock), $row['item']->unit, $row['point']->warehouse?->code ?? 'no warehouse',
                    $shortfall > 0 ? 'short by '.$this->n($shortfall).' '.$row['item']->unit : 'covered')];

                DemandForecastLine::create([
                    'demand_forecast_run_id' => $run->id, 'distribution_point_id' => $row['point']->id, 'item_id' => $row['item']->id,
                    'history' => $row['history'], 'weeks_with_history' => $model['weeks'], 'weekly_rate' => $model['level'], 'trend' => $model['trend'],
                    'forecast_qty' => $forecast, 'planned_qty' => $row['planned'], 'uplift_pct' => $row['uplift']['pct'], 'recommended_qty' => $recommended,
                    'stock_available' => $stock, 'shortfall' => $shortfall, 'confidence' => $this->confidence($model['weeks']), 'drivers' => $drivers,
                ]);
            }
            $run->update(['summary' => ['points' => $points->count(), 'items' => count($itemIds), 'lines' => count($rows), 'shortfalls' => $shortfalls, 'horizon_weeks' => round($horizonWeeks, 2)]]);

            return $run;
        });
    }

    public function confidence(int $weeks): string
    {
        $c = config('forecast.confidence');

        return $weeks >= $c['high'] ? 'high' : ($weeks >= $c['medium'] ? 'medium' : 'low');
    }

    public function latest(): ?DemandForecastRun
    {
        return DemandForecastRun::latest('generated_at')->latest('id')->first();
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
