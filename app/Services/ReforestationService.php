<?php

namespace App\Services;

use App\Enums\PlotStatus;
use App\Models\Block;
use App\Models\BlockRiskProfile;
use App\Models\PlantingRecord;
use App\Models\ReforestationPlot;
use App\Models\SurvivalSurvey;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Feature 18 – Reforestation tracking.
 *
 * Plots are planted in rounds and surveyed afterwards; the survival rate decides whether a plot
 * needs replanting (below the threshold), is simply growing, or counts as established.
 */
class ReforestationService
{
    /** @param array<string,mixed> $data */
    public function createPlot(array $data, User $user): ReforestationPlot
    {
        return DB::transaction(function () use ($data, $user) {
            return ReforestationPlot::create([
                'block_id' => $data['block_id'],
                'name' => trim($data['name']),
                'purpose' => $data['purpose'],
                'area_ha' => $data['area_ha'],
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'target_seedlings' => $data['target_seedlings'] ?? null,
                'partner_id' => $data['partner_id'] ?? null,
                'managed_by' => $data['managed_by'] ?? null,
                'status' => PlotStatus::Planned,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
        });
    }

    /** @param array<string,mixed> $data */
    public function updatePlot(ReforestationPlot $plot, array $data): ReforestationPlot
    {
        $plot->fill(collect($data)->only(['block_id', 'name', 'purpose', 'area_ha', 'latitude', 'longitude', 'target_seedlings', 'partner_id', 'managed_by', 'notes'])->all())->save();

        return $plot;
    }

    /** @param array<string,mixed> $data */
    public function recordPlanting(ReforestationPlot $plot, array $data, User $user): PlantingRecord
    {
        if ($plot->status === PlotStatus::Closed) {
            throw ValidationException::withMessages(['seedlings' => 'This plot is closed; reopen it before recording more plantings.']);
        }

        return DB::transaction(function () use ($plot, $data, $user) {
            $record = $plot->plantings()->create([
                'planted_on' => $data['planted_on'] ?? now()->toDateString(),
                'species' => trim($data['species']),
                'seedlings' => (int) $data['seedlings'],
                'source' => $data['source'] ?? null,
                'participants' => $data['participants'] ?? null,
                'planted_by' => $user->id,
                'notes' => $data['notes'] ?? null,
            ]);
            if ($plot->status === PlotStatus::Planned) {
                $plot->update(['status' => PlotStatus::Planted]);
            }

            return $record;
        });
    }

    /**
     * Record a survival count. The rate is alive ÷ sampled; a rate below the threshold flags the plot
     * for replanting, a good rate long enough after the first planting marks the plot established.
     *
     * @param  array<string,mixed>  $data
     */
    public function recordSurvey(ReforestationPlot $plot, array $data, User $user): SurvivalSurvey
    {
        $first = $plot->firstPlantedOn();
        if (! $first) {
            throw ValidationException::withMessages(['sampled' => 'Record a planting before a survival survey.']);
        }
        if ($plot->status === PlotStatus::Closed) {
            throw ValidationException::withMessages(['surveyed_on' => 'This plot is closed; reopen it before recording a survey.']);
        }
        if (! empty($data['surveyed_on']) && Carbon::parse($data['surveyed_on'])->startOfDay()->lt($first->startOfDay())) {
            throw ValidationException::withMessages(['surveyed_on' => 'A survey cannot be dated before the first planting on '.$first->format('d M Y').'.']);
        }
        $sampled = max(1, (int) $data['sampled']);
        $alive = min($sampled, max(0, (int) $data['alive']));
        $pct = round($alive / $sampled * 100, 1);
        $action = $data['action_needed'] ?? null;
        if (! $action || $action === 'none') {
            $action = $pct < (float) config('reforestation.survival_threshold_pct') ? 'replant' : 'none';
        }

        return DB::transaction(function () use ($plot, $data, $user, $sampled, $alive, $pct, $action) {
            $survey = $plot->surveys()->create([
                'surveyed_on' => $data['surveyed_on'] ?? now()->toDateString(),
                'sampled' => $sampled,
                'alive' => $alive,
                'survival_pct' => $pct,
                'avg_height_cm' => $data['avg_height_cm'] ?? null,
                'issues' => array_values(array_intersect(array_keys(config('reforestation.issues')), (array) ($data['issues'] ?? []))),
                'action_needed' => $action,
                'surveyed_by' => $user->id,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($plot->status === PlotStatus::Planted && $pct >= (float) config('reforestation.good_survival_pct')) {
                $first = $plot->firstPlantedOn();
                if ($first && $first->addDays((int) config('reforestation.establishment_days'))->lte($survey->surveyed_on)) {
                    $plot->update(['status' => PlotStatus::Established]);
                }
            } elseif ($plot->status === PlotStatus::Established && $pct < (float) config('reforestation.survival_threshold_pct')) {
                $plot->update(['status' => PlotStatus::Planted]);   // lost ground: back to being followed up
            }

            return $survey;
        });
    }

    public function close(ReforestationPlot $plot, ?string $reason): ReforestationPlot
    {
        $plot->update(['status' => PlotStatus::Closed, 'notes' => trim(($plot->notes ? $plot->notes."\n" : '').'Closed '.now()->format('d M Y').($reason ? ': '.$reason : ''))]);

        return $plot;
    }

    public function reopen(ReforestationPlot $plot): ReforestationPlot
    {
        $plot->update(['status' => $plot->plantings()->exists() ? PlotStatus::Planted : PlotStatus::Planned]);

        return $plot;
    }

    /** Expected seedlings for the plot's area at the configured density. */
    public function expectedSeedlings(ReforestationPlot $plot): int
    {
        return (int) round((float) $plot->area_ha * (int) config('reforestation.seedlings_per_hectare'));
    }

    /** Plots that need a visit: survival below the threshold, or a planted plot not surveyed for too long. */
    public function needsAttention(): Collection
    {
        return ReforestationPlot::open()->with('block')->withFigures()->orderBy('block_id')->orderBy('code')->get()
            ->filter(fn (ReforestationPlot $p) => $p->needsReplanting() || $p->surveyOverdue())
            ->values();
    }

    /** One row per block: plots, hectares, seedlings planted and alive, weighted survival and the Feature 15 vegetation cover. */
    public function byBlock(): Collection
    {
        $profiles = $this->vegetationCover();
        $plots = ReforestationPlot::with('block')->withFigures()->get()->groupBy('block_id');

        return Block::orderBy('code')->get()->map(function (Block $block) use ($plots, $profiles) {
            $rows = $plots->get($block->id, collect());
            $planted = $rows->sum(fn ($p) => $p->seedlingsPlanted());
            $alive = $rows->sum(fn ($p) => $p->seedlingsAlive());
            $surveyed = $rows->filter(fn ($p) => $p->survivalPct() !== null);
            $weight = $surveyed->sum(fn ($p) => $p->seedlingsPlanted());

            return [
                'block' => $block,
                'plots' => $rows->count(),
                'open' => $rows->where('status', '!=', PlotStatus::Closed)->count(),
                'area_ha' => round($rows->sum(fn ($p) => (float) $p->area_ha), 2),
                'planted' => $planted,
                'alive' => $alive,
                'survival' => $weight ? round($surveyed->sum(fn ($p) => $p->survivalPct() * $p->seedlingsPlanted()) / $weight, 1) : null,
                'replant' => $rows->filter(fn ($p) => $p->needsReplanting())->count(),
                'slope' => $rows->where('purpose', 'slope_stabilisation')->count(),
                'vegetation' => $profiles[$block->id] ?? null,
            ];
        })->filter(fn ($r) => $r['plots'] > 0)->values();
    }

    /** @return array<string,int|float|null> */
    public function totals(): array
    {
        $plots = ReforestationPlot::withFigures()->get();
        $planted = $plots->sum(fn ($p) => $p->seedlingsPlanted());
        $surveyed = $plots->filter(fn ($p) => $p->survivalPct() !== null);
        $weight = $surveyed->sum(fn ($p) => $p->seedlingsPlanted());

        return [
            'plots' => $plots->count(),
            'open' => $plots->where('status', '!=', PlotStatus::Closed)->count(),
            'area_ha' => round($plots->sum(fn ($p) => (float) $p->area_ha), 2),
            'planted' => $planted,
            'alive' => $plots->sum(fn ($p) => $p->seedlingsAlive()),
            'survival' => $weight ? round($surveyed->sum(fn ($p) => $p->survivalPct() * $p->seedlingsPlanted()) / $weight, 1) : null,
            'replant' => $plots->filter(fn ($p) => $p->needsReplanting())->count(),
            'established' => $plots->where('status', PlotStatus::Established)->count(),
        ];
    }

    /** Feature 15 vegetation cover per block id, when that feature is installed. */
    public function vegetationCover(): array
    {
        if (! class_exists(BlockRiskProfile::class) || ! Schema::hasTable('block_risk_profiles')) {
            return [];
        }

        return BlockRiskProfile::query()->pluck('vegetation_cover', 'block_id')->all();
    }

    /** Species planted overall, most seedlings first. */
    public function species(): Collection
    {
        return PlantingRecord::query()->selectRaw('species, sum(seedlings) as seedlings, count(*) as plantings')
            ->groupBy('species')->orderByDesc('seedlings')->get();
    }
}
