<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 15 – daily rainfall measured in a block.
 */
class RainfallReading extends Model
{
    protected $fillable = ['block_id', 'reading_date', 'rainfall_mm', 'source', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'reading_date' => 'date',
            'rainfall_mm' => 'decimal:1',
        ];
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
