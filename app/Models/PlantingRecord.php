<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 18 – one planting day on a plot.
 */
class PlantingRecord extends Model
{
    protected $fillable = ['reforestation_plot_id', 'planted_on', 'species', 'seedlings', 'source', 'participants', 'planted_by', 'notes'];

    protected function casts(): array
    {
        return ['planted_on' => 'date', 'seedlings' => 'integer', 'participants' => 'integer'];
    }

    public function plot(): BelongsTo
    {
        return $this->belongsTo(ReforestationPlot::class, 'reforestation_plot_id');
    }

    public function plantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'planted_by');
    }
}
