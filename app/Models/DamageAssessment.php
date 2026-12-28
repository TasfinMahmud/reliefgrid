<?php

namespace App\Models;

use App\Enums\DamageGrade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 13 – one visit to a damaged shelter: what the assessor saw (checklist),
 * the photos, and the resulting score, grade and recommendation.
 */
class DamageAssessment extends Model
{
    public const CAUSES = [
        'storm' => 'Storm / wind',
        'flood' => 'Flood',
        'landslide' => 'Landslide',
        'fire' => 'Fire',
        'wear' => 'Wear and tear',
        'other' => 'Other',
    ];

    public const FLOOR = ['intact' => 'Intact', 'cracked' => 'Cracked / uneven', 'washed_out' => 'Washed out'];

    public const STRUCTURE = ['stable' => 'Stable', 'leaning' => 'Leaning / loose frame', 'collapsing' => 'Collapsing / collapsed'];

    public const WATER = ['dry' => 'Dry', 'wet' => 'Water entering', 'flooded' => 'Flooded'];

    public const EXPOSURE = ['none' => 'None', 'slope' => 'Below or on a steep slope', 'stream' => 'Next to a stream / drain', 'both' => 'Slope and stream'];

    protected $fillable = [
        'code', 'household_id', 'block_id', 'shelter_repair_request_id', 'shelter_number', 'cause', 'damaged_on', 'checklist',
        'score', 'grade', 'drivers', 'method', 'photo_adjustment', 'occupied', 'status', 'notes', 'assessed_by', 'assessed_at', 'finalised_at',
    ];

    protected function casts(): array
    {
        return [
            'grade' => DamageGrade::class,
            'checklist' => 'array',
            'drivers' => 'array',
            'score' => 'decimal:1',
            'photo_adjustment' => 'decimal:1',
            'occupied' => 'boolean',
            'damaged_on' => 'date',
            'assessed_at' => 'datetime',
            'finalised_at' => 'datetime',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function repairRequest(): BelongsTo
    {
        return $this->belongsTo(ShelterRepairRequest::class, 'shelter_repair_request_id');
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DamagePhoto::class)->orderBy('id');
    }

    public function scopeFinal(Builder $query): Builder
    {
        return $query->where('status', 'final');
    }

    public function isFinal(): bool
    {
        return $this->status === 'final';
    }

    public function causeLabel(): string
    {
        return self::CAUSES[$this->cause] ?? ucfirst($this->cause);
    }

    /** @return array{action: string, kit: string} */
    public function recommendation(): array
    {
        return config('damage.recommendations')[$this->grade->value];
    }

    public static function nextCode(): string
    {
        return sprintf('DA-%05d', (int) static::max('id') + 1);
    }
}
