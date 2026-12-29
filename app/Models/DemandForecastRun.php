<?php

namespace App\Models;

use App\Models\Concerns\HasRecordCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 6 – a forecast generated at one moment for every active distribution point.
 */
class DemandForecastRun extends Model
{
    use HasRecordCode;

    public const CODE_FORMAT = 'FC-%05d';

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
}
