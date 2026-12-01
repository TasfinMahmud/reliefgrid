<?php

namespace App\Models;

use App\Enums\DispatchStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 7 – a load of stock sent from a warehouse to a distribution point.
 *
 * Stock leaves the warehouse ledger when the dispatch departs; the receipt at
 * the destination is compared line by line with what was sent.
 */
class Dispatch extends Model
{
    protected $fillable = [
        'code', 'warehouse_id', 'destination_block_id', 'destination_point', 'planned_for', 'vehicle_id', 'status', 'notes',
        'created_by', 'dispatched_by', 'dispatched_at', 'arrived_at', 'received_by', 'received_by_name', 'delivered_at',
        'receipt_notes', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => DispatchStatus::class,
            'planned_for' => 'date',
            'dispatched_at' => 'datetime',
            'arrived_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function destinationBlock(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'destination_block_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function dispatchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DispatchLine::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DispatchEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function discrepancies(): HasMany
    {
        return $this->hasMany(DispatchDiscrepancy::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', [DispatchStatus::Delivered->value, DispatchStatus::Cancelled->value]);
    }

    public function isPlanned(): bool
    {
        return $this->status === DispatchStatus::Planned;
    }

    /** Estimated load in kg: items measured in kg or litres (≈ kg); pieces are listed separately. */
    public function estimatedLoadKg(): float
    {
        return round((float) $this->lines->filter(fn (DispatchLine $l) => in_array(strtolower($l->item->unit), ['kg', 'litre', 'liter', 'l'], true))->sum('quantity'), 2);
    }

    public function pieceCount(): float
    {
        return round((float) $this->lines->reject(fn (DispatchLine $l) => in_array(strtolower($l->item->unit), ['kg', 'litre', 'liter', 'l'], true))->sum('quantity'), 2);
    }

    public static function nextCode(): string
    {
        return sprintf('DSP-%05d', ((int) static::max('id')) + 1);
    }
}
