<?php

namespace App\Models;

use App\Enums\DispatchStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 7 – a vehicle used for last-mile dispatch.
 */
class Vehicle extends Model
{
    public const TYPES = [
        'truck' => 'Truck',
        'pickup' => 'Pickup',
        'van' => 'Van',
        'tomtom' => 'Tomtom / easy-bike',
        'boat' => 'Boat',
    ];

    protected $fillable = ['registration_number', 'type', 'capacity_kg', 'driver_name', 'driver_phone', 'is_active', 'notes'];

    protected function casts(): array
    {
        return [
            'capacity_kg' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class)->orderByDesc('planned_for');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** The dispatch this vehicle is currently on the road with, if any. */
    public function currentDispatch(?int $except = null): ?Dispatch
    {
        return Dispatch::where('vehicle_id', $this->id)
            ->whereIn('status', array_map(fn (DispatchStatus $s) => $s->value, [DispatchStatus::Dispatched, DispatchStatus::InTransit, DispatchStatus::Arrived]))
            ->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->first();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->registration_number.' · '.$this->typeLabel().($this->capacity_kg ? ' ('.rtrim(rtrim(number_format((float) $this->capacity_kg, 2), '0'), '.').' kg)' : '');
    }
}
