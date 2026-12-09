<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 6 – a forecast generated at one moment for every active distribution point.
 */
class DemandForecastRun extends Model
{
    protected $fillable = ['code', 'horizon_days', 'method', 'generated_by', 'generated_at', 'summary', 'notes'];

    protected function casts(): array
    {
        return [
            'horizon_days' => 'integer',
            'generated_at' => 'datetime',
            'summary' => 'array',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DemandForecastLine::class)->orderByDesc('shortfall')->orderByDesc('recommended_qty');
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function shortfalls(): HasMany
    {
        return $this->lines()->where('shortfall', '>', 0);
    }

    public static function nextCode(): string
    {
        return sprintf('FC-%05d', (int) static::max('id') + 1);
    }
}
