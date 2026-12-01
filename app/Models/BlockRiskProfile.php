<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 15 – terrain of a block used by the risk score.
 */
class BlockRiskProfile extends Model
{
    public const DRAINAGE = ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor'];

    public const VEGETATION = ['dense' => 'Dense', 'moderate' => 'Moderate', 'sparse' => 'Sparse / bare'];

    protected $fillable = ['block_id', 'slope_degrees', 'height_above_stream_m', 'distance_to_stream_m', 'drainage', 'vegetation_cover', 'notes', 'updated_by'];

    protected function casts(): array
    {
        return [
            'slope_degrees' => 'decimal:2',
            'height_above_stream_m' => 'decimal:2',
            'distance_to_stream_m' => 'integer',
        ];
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
