<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 3 – quantity of one item handed over from one stock batch.
 */
class DistributionIssuanceLine extends Model
{
    protected $fillable = ['distribution_issuance_id', 'entitlement_id', 'item_id', 'stock_batch_id', 'quantity', 'stock_movement_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2'];
    }

    public function issuance(): BelongsTo
    {
        return $this->belongsTo(DistributionIssuance::class, 'distribution_issuance_id');
    }

    public function entitlement(): BelongsTo
    {
        return $this->belongsTo(Entitlement::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }
}
