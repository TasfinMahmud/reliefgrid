<?php

namespace App\Models;

use App\Enums\DispatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 7 – one entry in a dispatch's tracking trail.
 */
class DispatchEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['dispatch_id', 'status', 'location', 'note', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return [
            'status' => DispatchStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
