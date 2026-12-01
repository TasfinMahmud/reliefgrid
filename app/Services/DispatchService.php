<?php

namespace App\Services;

use App\Enums\DiscrepancyStatus;
use App\Enums\DispatchStatus;
use App\Models\Block;
use App\Models\Dispatch;
use App\Models\DispatchDiscrepancy;
use App\Models\DispatchEvent;
use App\Models\DispatchLine;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Feature 7 – Last-mile dispatch and delivery confirmation.
 *
 * Business rules
 *  - A dispatch is planned with lines taken from stock batches of its warehouse; the
 *    planned quantity of a batch can never exceed what is free (balance minus pending
 *    transfers minus other planned dispatches).
 *  - It can only depart with a vehicle that is active, not already on the road and not
 *    overloaded. Departure writes one `issue` entry per line to the Feature 5 ledger.
 *  - Every status change is a timestamped tracking event.
 *  - The receipt is confirmed line by line by someone other than the dispatcher; every
 *    difference between dispatched and received creates a discrepancy record that stays
 *    open until a coordinator resolves it.
 */
class DispatchService
{
    public function __construct(private readonly StockService $stock) {}

    /** @param array{warehouse_id:int, destination_block_id:int, destination_point:string, planned_for:string, vehicle_id?:?int, notes?:?string} $data */
    public function plan(array $data, User $actor): Dispatch
    {
        $warehouse = Warehouse::findOrFail($data['warehouse_id']);
        if (! $warehouse->is_active) {
            throw ValidationException::withMessages(['warehouse_id' => 'The selected warehouse is not active.']);
        }
        Block::findOrFail($data['destination_block_id']);

        return DB::transaction(function () use ($data, $actor) {
            $dispatch = Dispatch::create([
                'code' => Dispatch::nextCode(),
                'warehouse_id' => $data['warehouse_id'],
                'destination_block_id' => $data['destination_block_id'],
                'destination_point' => $data['destination_point'],
                'planned_for' => $data['planned_for'],
                'status' => DispatchStatus::Planned,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);
            $this->event($dispatch, DispatchStatus::Planned, $actor, 'Dispatch planned for '.$dispatch->planned_for->format('d M Y').'.');

            if (! empty($data['vehicle_id'])) {
                $this->assignVehicle($dispatch, Vehicle::findOrFail($data['vehicle_id']), $actor);
            }

            return $dispatch;
        });
    }

    public function addLine(Dispatch $dispatch, StockBatch $batch, float $quantity, User $actor): DispatchLine
    {
        $this->assertPlanned($dispatch);
        $quantity = round($quantity, 2);
        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'The quantity must be greater than zero.']);
        }
        if ($batch->warehouse_id !== $dispatch->warehouse_id) {
            throw ValidationException::withMessages(['stock_batch_id' => 'The batch must be in the dispatching warehouse.']);
        }
        if ($batch->isExpired()) {
            throw ValidationException::withMessages(['stock_batch_id' => 'Expired stock cannot be dispatched.']);
        }

        $existing = $dispatch->lines()->where('stock_batch_id', $batch->id)->first();
        $free = $this->freeQuantity($batch, $dispatch->id);
        $total = round($quantity + (float) ($existing?->quantity ?? 0), 2);
        if ($total > $free) {
            throw ValidationException::withMessages(['quantity' => sprintf(
                'Only %s %s of batch %s is free (balance minus pending transfers and other planned dispatches).',
                $this->n($free), $batch->item->unit, $batch->batch_number)]);
        }

        if ($existing) {
            $existing->update(['quantity' => $total]);

            return $existing;
        }

        return $dispatch->lines()->create(['stock_batch_id' => $batch->id, 'item_id' => $batch->item_id, 'quantity' => $quantity]);
    }

    public function removeLine(Dispatch $dispatch, DispatchLine $line): void
    {
        $this->assertPlanned($dispatch);
        abort_unless($line->dispatch_id === $dispatch->id, 404);
        $line->delete();
    }

    public function assignVehicle(Dispatch $dispatch, Vehicle $vehicle, User $actor): Dispatch
    {
        $this->assertPlanned($dispatch);
        if (! $vehicle->is_active) {
            throw ValidationException::withMessages(['vehicle_id' => 'This vehicle is not active.']);
        }
        $dispatch->vehicle_id = $vehicle->id;
        $dispatch->save();
        $this->event($dispatch, DispatchStatus::Planned, $actor, 'Vehicle '.$vehicle->registration_number.' assigned'.($vehicle->driver_name ? ' (driver '.$vehicle->driver_name.')' : '').'.');

        return $dispatch;
    }

    /** The vehicle leaves: stock is issued from the warehouse ledger and the manifest is locked. */
    public function depart(Dispatch $dispatch, User $actor, ?string $note = null): Dispatch
    {
        $this->assertPlanned($dispatch);
        $dispatch->load(['lines.batch.item', 'lines.item', 'vehicle']);

        if ($dispatch->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item before dispatching.']);
        }
        $vehicle = $dispatch->vehicle;
        if (! $vehicle) {
            throw ValidationException::withMessages(['vehicle_id' => 'Assign a vehicle before dispatching.']);
        }
        if (! $vehicle->is_active) {
            throw ValidationException::withMessages(['vehicle_id' => 'The assigned vehicle is no longer active.']);
        }
        if ($busy = $vehicle->currentDispatch($dispatch->id)) {
            throw ValidationException::withMessages(['vehicle_id' => "Vehicle {$vehicle->registration_number} is still on the road with {$busy->code}."]);
        }
        $load = $dispatch->estimatedLoadKg();
        if ($vehicle->capacity_kg && $load > (float) $vehicle->capacity_kg) {
            throw ValidationException::withMessages(['vehicle_id' => sprintf(
                'The load (%s kg) exceeds the capacity of %s (%s kg).', $this->n($load), $vehicle->registration_number, $this->n((float) $vehicle->capacity_kg))]);
        }

        return DB::transaction(function () use ($dispatch, $actor, $note) {
            foreach ($dispatch->lines as $line) {
                $movement = $this->stock->issue($line->batch, (float) $line->quantity, $actor, $dispatch,
                    sprintf('Dispatch %s to %s, %s', $dispatch->code, $dispatch->destinationBlock->code, $dispatch->destination_point));
                $line->update(['stock_movement_id' => $movement->id]);
            }

            $dispatch->status = DispatchStatus::Dispatched;
            $dispatch->dispatched_by = $actor->id;
            $dispatch->dispatched_at = now();
            $dispatch->save();
            $this->event($dispatch, DispatchStatus::Dispatched, $actor, $note ?: 'Loaded and departed from '.$dispatch->warehouse->code.'.', $dispatch->warehouse->code);

            return $dispatch;
        });
    }

    /** En-route tracking: checkpoints, delays and arrival. */
    public function track(Dispatch $dispatch, DispatchStatus $status, User $actor, ?string $note = null, ?string $location = null): Dispatch
    {
        if (! in_array($status, [DispatchStatus::InTransit, DispatchStatus::Arrived], true) || ! $dispatch->status->canTransitionTo($status)) {
            throw ValidationException::withMessages(['status' => "A {$dispatch->status->label()} dispatch cannot be marked {$status->label()}."]);
        }

        $dispatch->status = $status;
        if ($status === DispatchStatus::Arrived) {
            $dispatch->arrived_at = now();
        }
        $dispatch->save();
        $this->event($dispatch, $status, $actor, $note, $location);

        return $dispatch;
    }

    /**
     * Confirm the receipt at the destination. Every line needs a received quantity;
     * any difference creates a discrepancy automatically.
     *
     * @param  array<int|string, float|string>  $received  dispatch_line_id => quantity received in good condition
     * @param  array<int|string, ?string>  $conditions  dispatch_line_id => condition note
     */
    public function confirmReceipt(Dispatch $dispatch, array $received, string $receivedByName, User $actor, ?string $notes = null, array $conditions = []): Dispatch
    {
        if (! $dispatch->status->canTransitionTo(DispatchStatus::Delivered)) {
            throw ValidationException::withMessages(['status' => 'Only a dispatch that is on the road can be received.']);
        }
        if ($dispatch->dispatched_by === $actor->id && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['received' => 'The receipt must be confirmed by someone other than the person who dispatched it.']);
        }

        $dispatch->load('lines.item');
        foreach ($dispatch->lines as $line) {
            $value = $received[$line->id] ?? null;
            if ($value === null || $value === '' || ! is_numeric($value) || (float) $value < 0) {
                throw ValidationException::withMessages(["received.{$line->id}" => "Enter the quantity of {$line->item->name} received (0 or more)."]);
            }
        }

        return DB::transaction(function () use ($dispatch, $received, $receivedByName, $actor, $notes, $conditions) {
            $count = 0;
            foreach ($dispatch->lines as $line) {
                $got = round((float) $received[$line->id], 2);
                $line->update(['received_quantity' => $got, 'condition_note' => $conditions[$line->id] ?? null]);
                $difference = round($got - (float) $line->quantity, 2);
                if (abs($difference) >= 0.01) {
                    DispatchDiscrepancy::create([
                        'dispatch_id' => $dispatch->id,
                        'dispatch_line_id' => $line->id,
                        'item_id' => $line->item_id,
                        'dispatched_quantity' => $line->quantity,
                        'received_quantity' => $got,
                        'difference' => $difference,
                        'type' => $difference < 0 ? 'shortage' : 'excess',
                        'status' => DiscrepancyStatus::Open,
                    ]);
                    $count++;
                }
            }

            $dispatch->status = DispatchStatus::Delivered;
            $dispatch->arrived_at ??= now();
            $dispatch->delivered_at = now();
            $dispatch->received_by = $actor->id;
            $dispatch->received_by_name = $receivedByName;
            $dispatch->receipt_notes = $notes;
            $dispatch->save();
            $this->event($dispatch, DispatchStatus::Delivered, $actor,
                'Receipt confirmed by '.$receivedByName.'. '.($count ? $count.' discrepanc'.($count === 1 ? 'y' : 'ies').' recorded for review.' : 'All quantities match.'),
                $dispatch->destination_point);

            return $dispatch;
        });
    }

    public function resolveDiscrepancy(DispatchDiscrepancy $discrepancy, string $note, User $actor): DispatchDiscrepancy
    {
        if (! $discrepancy->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This discrepancy is already resolved.']);
        }
        $discrepancy->update([
            'status' => DiscrepancyStatus::Resolved,
            'resolution_note' => $note,
            'resolved_by' => $actor->id,
            'resolved_at' => now(),
        ]);

        return $discrepancy;
    }

    public function cancel(Dispatch $dispatch, string $reason, User $actor): Dispatch
    {
        $this->assertPlanned($dispatch);
        $dispatch->status = DispatchStatus::Cancelled;
        $dispatch->cancelled_at = now();
        $dispatch->cancel_reason = $reason;
        $dispatch->save();
        $this->event($dispatch, DispatchStatus::Cancelled, $actor, $reason);

        return $dispatch;
    }

    /** What can still be planned from a batch: balance − pending transfers − other planned dispatches. */
    public function freeQuantity(StockBatch $batch, ?int $exceptDispatchId = null): float
    {
        $reserved = DispatchLine::where('stock_batch_id', $batch->id)
            ->whereIn('dispatch_id', Dispatch::where('status', DispatchStatus::Planned->value)
                ->when($exceptDispatchId, fn ($q) => $q->where('id', '!=', $exceptDispatchId))->select('id'))
            ->sum('quantity');

        return round(max(0, $this->stock->batchBalance($batch) - $this->stock->pendingTransferQuantity($batch) - (float) $reserved), 2);
    }

    private function assertPlanned(Dispatch $dispatch): void
    {
        if (! $dispatch->isPlanned()) {
            throw ValidationException::withMessages(['status' => "Dispatch {$dispatch->code} is {$dispatch->status->label()} and can no longer be changed."]);
        }
    }

    private function event(Dispatch $dispatch, DispatchStatus $status, User $actor, ?string $note, ?string $location = null): void
    {
        DispatchEvent::create([
            'dispatch_id' => $dispatch->id,
            'status' => $status,
            'location' => $location,
            'note' => $note,
            'user_id' => $actor->id,
            'created_at' => now(),
        ]);
    }

    private function n(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
