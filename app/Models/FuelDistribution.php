<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 17 – one handover in the fuel programme (starter kit, refill, return, exchange).
 */
class FuelDistribution extends Model
{
    public const TYPES = [
        'starter_kit' => 'Starter kit',
        'refill' => 'Refill',
        'return' => 'Cylinder returned',
        'exchange' => 'Faulty cylinder exchanged',
    ];

    protected $fillable = [
        'fuel_enrolment_id', 'type', 'cylinder_serial_out', 'cylinder_serial_in', 'warehouse_id', 'stock_movement_id',
        'days_since_last', 'early', 'reason', 'note', 'distributed_at', 'distributed_by',
    ];

    protected function casts(): array
    {
        return [
            'early' => 'boolean',
            'days_since_last' => 'integer',
            'distributed_at' => 'datetime',
        ];
    }

    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(FuelEnrolment::class, 'fuel_enrolment_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function distributedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'distributed_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function badgeClass(): string
    {
        return match ($this->type) {
            'starter_kit' => 'bg-primary',
            'refill' => $this->early ? 'bg-warning text-dark' : 'bg-success',
            'return' => 'bg-secondary',
            'exchange' => 'bg-info text-dark',
            default => 'bg-light text-dark border',
        };
    }
}
