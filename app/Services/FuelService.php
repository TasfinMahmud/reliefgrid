<?php

namespace App\Services;

use App\Enums\FuelEnrolmentStatus;
use App\Models\Block;
use App\Models\FuelDistribution;
use App\Models\FuelEnrolment;
use App\Models\Household;
use App\Models\Item;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 17 – Clean fuel (LPG) distribution tracking.
 *
 * Enrol a household (starter kit), hand over refills at the interval set by its
 * size, take empty or faulty cylinders back and record safety checks. Every full
 * cylinder is issued through the Feature 5 stock ledger when LPG stock exists in
 * the chosen warehouse. Early refills are flagged with a reason (possible resale),
 * overdue households are listed by block (possibly back to firewood).
 */
class FuelService
{
    // ------------------------------------------------------------------
    // Rules
    // ------------------------------------------------------------------

    public function intervalFor(int $householdSize): int
    {
        $bands = config('fuel.refill_intervals');
        foreach ($bands as $band) {
            if ($householdSize <= $band['max_size']) {
                return (int) $band['days'];
            }
        }
        $last = end($bands);

        return (int) $last['days'];
    }

    /** Is a refill on this day early for the enrolment? */
    public function isEarly(FuelEnrolment $enrolment, Carbon $at): bool
    {
        $days = $enrolment->daysSinceLastFill($at);

        return $days !== null && $days < $enrolment->refill_interval_days * (float) config('fuel.early_refill_ratio');
    }

    // ------------------------------------------------------------------
    // Enrolment and handovers
    // ------------------------------------------------------------------

    /** @param array<string,mixed> $data */
    public function enrol(Household $household, array $data, User $actor): FuelEnrolment
    {
        if (! $household->isActive()) {
            throw ValidationException::withMessages(['household_code' => 'Only active households can be enrolled.']);
        }
        $previous = FuelEnrolment::where('household_id', $household->id)->first();
        if ($previous && $previous->status !== FuelEnrolmentStatus::Exited) {
            throw ValidationException::withMessages(['household_code' => 'This household is already enrolled.']);
        }
        $at = isset($data['enrolled_at']) ? Carbon::parse($data['enrolled_at']) : now();
        if ($previous) {
            return $this->reEnrol($previous, $household, $data, $actor, $at);
        }

        return DB::transaction(function () use ($household, $data, $actor, $at) {
            $enrolment = FuelEnrolment::create([
                'household_id' => $household->id,
                'block_id' => $household->block_id,
                'cylinder_size_kg' => (int) config('fuel.cylinder_size_kg'),
                'refill_interval_days' => $this->intervalFor((int) $household->household_size),
                'stove_serial' => $data['stove_serial'] ?? null,
                'current_cylinder_serial' => $data['cylinder_serial'] ?? null,
                'status' => FuelEnrolmentStatus::Active,
                'enrolled_at' => $at,
                'enrolled_by' => $actor->id,
                'last_safety_check_at' => $at,
                'safety_check_result' => 'ok',
                'notes' => $data['notes'] ?? null,
            ]);
            $this->record($enrolment, 'starter_kit', $actor, $at, ['cylinder_serial_out' => $data['cylinder_serial'] ?? null, 'note' => 'Starter kit: '.implode(', ', config('fuel.starter_kit'))], $data['warehouse_id'] ?? null);

            return $enrolment;
        });
    }

    /**
     * A household that left the programme comes back: the same enrolment is opened again (one enrolment
     * per household), a new starter kit is handed over and the refill clock starts from that day. What
     * happened before stays in the handover history and in the notes.
     *
     * @param  array<string,mixed>  $data
     */
    private function reEnrol(FuelEnrolment $enrolment, Household $household, array $data, User $actor, Carbon $at): FuelEnrolment
    {
        if ($enrolment->exited_at && $at->lt($enrolment->exited_at)) {
            throw ValidationException::withMessages(['enrolled_at' => 'The household left the programme on '.$enrolment->exited_at->format('d M Y').'; it cannot be enrolled again before that day.']);
        }

        return DB::transaction(function () use ($enrolment, $household, $data, $actor, $at) {
            $history = sprintf('Re-enrolled on %s (left on %s: %s).', $at->format('d M Y'), $enrolment->exited_at?->format('d M Y') ?? 'an unknown date', $enrolment->exit_reason ?: 'no reason recorded');
            $enrolment->fill([
                'block_id' => $household->block_id,
                'refill_interval_days' => $this->intervalFor((int) $household->household_size),
                'stove_serial' => $data['stove_serial'] ?? $enrolment->stove_serial,
                'current_cylinder_serial' => $data['cylinder_serial'] ?? null,
                'status' => FuelEnrolmentStatus::Active,
                'enrolled_at' => $at, 'enrolled_by' => $actor->id,
                'last_refill_at' => null, 'early_refill_count' => 0,
                'last_safety_check_at' => $at, 'safety_check_result' => 'ok', 'safety_notes' => null,
                'exit_reason' => null, 'exited_at' => null,
                'notes' => mb_substr(trim(($enrolment->notes ? $enrolment->notes."\n" : '').$history.(! empty($data['notes']) ? "\n".$data['notes'] : '')), -1000),
            ])->save();
            $this->record($enrolment, 'starter_kit', $actor, $at, ['cylinder_serial_out' => $data['cylinder_serial'] ?? null, 'note' => 'Starter kit on re-enrolment: '.implode(', ', config('fuel.starter_kit'))], $data['warehouse_id'] ?? null);

            return $enrolment;
        });
    }

    /** @param array<string,mixed> $data  cylinder_serial_out, cylinder_serial_in, warehouse_id, reason, note, distributed_at */
    public function refill(FuelEnrolment $enrolment, array $data, User $actor): FuelDistribution
    {
        $at = isset($data['distributed_at']) ? Carbon::parse($data['distributed_at']) : now();

        return DB::transaction(function () use ($enrolment, $data, $actor, $at) {
            // Take the row for ourselves and read it again: of two refills sent at the same moment the second
            // waits here, then sees the first one and is treated as the early refill it is.
            FuelEnrolment::whereKey($enrolment->getKey())->lockForUpdate()->first();
            $enrolment->refresh();
            $this->assertActive($enrolment);
            $last = $enrolment->lastFillAt();
            if ($last && $at->lt($last)) {
                throw ValidationException::withMessages(['distributed_at' => 'A refill cannot be dated before the previous handover on '.$last->format('d M Y H:i').'.']);
            }
            $days = $enrolment->daysSinceLastFill($at);
            $early = $this->isEarly($enrolment, $at);
            if ($early && empty($data['reason'])) {
                throw ValidationException::withMessages(['reason' => sprintf('This refill comes after %d days; the interval is %d. Give the reason for the early refill.', $days, $enrolment->refill_interval_days)]);
            }
            $distribution = $this->record($enrolment, 'refill', $actor, $at, [
                'cylinder_serial_out' => $data['cylinder_serial_out'] ?? null, 'cylinder_serial_in' => $data['cylinder_serial_in'] ?? $enrolment->current_cylinder_serial,
                'days_since_last' => $days, 'early' => $early, 'reason' => $early ? $data['reason'] : null, 'note' => $data['note'] ?? null,
            ], $data['warehouse_id'] ?? null);
            $enrolment->fill([
                'last_refill_at' => $at, 'refill_count' => $enrolment->refill_count + 1, 'early_refill_count' => $enrolment->early_refill_count + ($early ? 1 : 0),
                'current_cylinder_serial' => $data['cylinder_serial_out'] ?? $enrolment->current_cylinder_serial,
            ])->save();

            return $distribution;
        });
    }

    /** A faulty cylinder is swapped (no new interval starts); an empty one can also just be returned. */
    public function exchange(FuelEnrolment $enrolment, string $type, array $data, User $actor): FuelDistribution
    {
        $this->assertActive($enrolment);
        if (! in_array($type, ['exchange', 'return'], true)) {
            throw ValidationException::withMessages(['type' => 'Unknown handover type.']);
        }
        $at = isset($data['distributed_at']) ? Carbon::parse($data['distributed_at']) : now();

        return DB::transaction(function () use ($enrolment, $type, $data, $actor, $at) {
            $distribution = $this->record($enrolment, $type, $actor, $at, [
                'cylinder_serial_out' => $type === 'exchange' ? ($data['cylinder_serial_out'] ?? null) : null,
                'cylinder_serial_in' => $data['cylinder_serial_in'] ?? $enrolment->current_cylinder_serial,
                'note' => $data['note'] ?? null,
            ], $type === 'exchange' ? ($data['warehouse_id'] ?? null) : null);
            $enrolment->fill(['current_cylinder_serial' => $type === 'exchange' ? ($data['cylinder_serial_out'] ?? null) : null])->save();

            return $distribution;
        });
    }

    public function safetyCheck(FuelEnrolment $enrolment, string $result, ?string $notes, User $actor, ?Carbon $at = null): FuelEnrolment
    {
        $this->assertActive($enrolment);
        if (! in_array($result, ['ok', 'issues'], true)) {
            throw ValidationException::withMessages(['result' => 'Result must be ok or issues.']);
        }
        $enrolment->fill(['last_safety_check_at' => $at ?? now(), 'safety_check_result' => $result, 'safety_notes' => $notes])->save();
        if ($result === 'issues') {
            $enrolment->fill(['status' => FuelEnrolmentStatus::Suspended])->save(); // no refill until the stove or hose is fixed
        }

        return $enrolment;
    }

    public function reactivate(FuelEnrolment $enrolment, User $actor, ?string $note = null): FuelEnrolment
    {
        if ($enrolment->status !== FuelEnrolmentStatus::Suspended) {
            throw ValidationException::withMessages(['status' => 'Only a suspended enrolment can be reactivated.']);
        }
        $enrolment->fill(['status' => FuelEnrolmentStatus::Active, 'safety_check_result' => 'ok', 'safety_notes' => $note ?? $enrolment->safety_notes, 'last_safety_check_at' => now()])->save();

        return $enrolment;
    }

    public function exit(FuelEnrolment $enrolment, string $reason, User $actor): FuelEnrolment
    {
        if ($enrolment->status === FuelEnrolmentStatus::Exited) {
            throw ValidationException::withMessages(['status' => 'This household has already left the programme.']);
        }
        $enrolment->fill(['status' => FuelEnrolmentStatus::Exited, 'exit_reason' => $reason, 'exited_at' => now()])->save();

        return $enrolment;
    }

    // ------------------------------------------------------------------
    // Monitoring
    // ------------------------------------------------------------------

    /** @return Collection<int, FuelEnrolment> */
    public function overdue(?Carbon $now = null): Collection
    {
        return FuelEnrolment::active()->with(['household', 'block'])->get()->filter(fn (FuelEnrolment $e) => $e->isOverdue($now))
            ->sortByDesc(fn (FuelEnrolment $e) => $e->daysSinceLastFill($now))->values();
    }

    /** @return Collection<int, FuelEnrolment> */
    public function dueSoon(?Carbon $now = null): Collection
    {
        return FuelEnrolment::active()->with(['household', 'block'])->get()->filter(fn (FuelEnrolment $e) => $e->isDueSoon($now))
            ->sortBy(fn (FuelEnrolment $e) => $e->nextRefillDue())->values();
    }

    /** Households with more early refills than the programme tolerates. */
    public function forReview(): Collection
    {
        return FuelEnrolment::with(['household', 'block'])->where('early_refill_count', '>', (int) config('fuel.max_early_refills_before_review'))->orderByDesc('early_refill_count')->get();
    }

    /**
     * Enrolled vs active households per block.
     *
     * @return Collection<int, array{block: Block, households: int, enrolled: int, active: int, overdue: int, coverage: int}>
     */
    public function coverage(?Carbon $now = null): Collection
    {
        $enrolments = FuelEnrolment::with('household')->get()->groupBy('block_id');
        $households = Household::active()->selectRaw('block_id, COUNT(*) as n')->groupBy('block_id')->pluck('n', 'block_id');

        return Block::orderBy('code')->get()->map(function (Block $block) use ($enrolments, $households, $now) {
            $rows = $enrolments->get($block->id, collect());
            $active = $rows->filter->isActive();
            $total = (int) ($households[$block->id] ?? 0);

            return ['block' => $block, 'households' => $total, 'enrolled' => $rows->count(), 'active' => $active->count(),
                'overdue' => $active->filter(fn ($e) => $e->isOverdue($now))->count(), 'coverage' => $total ? (int) round($active->count() / $total * 100) : 0];
        });
    }

    /** LPG batches with stock per warehouse (Feature 5), for the handover forms. */
    public function stockByWarehouse(): Collection
    {
        $item = Item::where('code', config('fuel.item_code'))->first();
        if (! $item || ! class_exists(StockService::class)) {
            return collect();
        }

        return Warehouse::where('is_active', true)->orderBy('code')->get()->map(function (Warehouse $w) use ($item) {
            $balance = app(StockService::class)->warehouseBatches($w)->filter(fn ($row) => $row['batch']->item_id === $item->id)->sum('balance');

            return ['warehouse' => $w, 'balance' => (float) $balance];
        });
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /** Write the handover and, for a full cylinder, issue one LPG unit from the warehouse ledger when stock exists. */
    private function record(FuelEnrolment $enrolment, string $type, User $actor, Carbon $at, array $attributes, ?int $warehouseId): FuelDistribution
    {
        $movementId = null;
        $note = $attributes['note'] ?? null;
        if (in_array($type, ['starter_kit', 'refill', 'exchange'], true) && $warehouseId && class_exists(StockService::class)) {
            $item = Item::where('code', config('fuel.item_code'))->first();
            $warehouse = Warehouse::find($warehouseId);
            if ($item && $warehouse) {
                $stock = app(StockService::class);
                $batch = $stock->warehouseBatches($warehouse)->first(fn ($row) => $row['batch']->item_id === $item->id && $row['balance'] >= 1);
                if (! $batch) {
                    throw ValidationException::withMessages(['warehouse_id' => "No LPG cylinder in stock at {$warehouse->code}. Receive stock first or choose another warehouse."]);
                }
                $movementId = $stock->issue($batch['batch'], 1, $actor, $enrolment, "LPG {$type} for {$enrolment->code} ({$enrolment->household?->code})")->id;
            }
        }

        return FuelDistribution::create($attributes + [
            'fuel_enrolment_id' => $enrolment->id, 'type' => $type, 'warehouse_id' => $warehouseId, 'stock_movement_id' => $movementId,
            'distributed_at' => $at, 'distributed_by' => $actor->id, 'note' => $note,
        ]);
    }

    private function assertActive(FuelEnrolment $enrolment): void
    {
        if (! $enrolment->isActive()) {
            throw ValidationException::withMessages(['status' => 'This enrolment is '.$enrolment->status->label().'; no handover is possible.']);
        }
    }
}
