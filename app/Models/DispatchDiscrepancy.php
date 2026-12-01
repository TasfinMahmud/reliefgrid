<?php

namespace App\Models;

use App\Enums\DiscrepancyStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 7 – recorded automatically when the quantity received at the
 * destination differs from the quantity dispatched.
 */
class DispatchDiscrepancy extends Model
{
    protected $fillable = [
        'dispatch_id', 'dispatch_line_id', 'item_id', 'dispatched_quantity', 'received_quantity', 'difference',
        'type', 'status', 'resolution_note', 'resolved_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => DiscrepancyStatus::class,
            'dispatched_quantity' => 'decimal:2',
            'received_quantity' => 'decimal:2',
            'difference' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(DispatchLine::class, 'dispatch_line_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', DiscrepancyStatus::Open->value);
    }

    public function isOpen(): bool
    {
        return $this->status === DiscrepancyStatus::Open;
    }
}
