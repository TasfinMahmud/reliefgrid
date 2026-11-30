<?php

namespace App\Models;

use App\Enums\DistributionExceptionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 3 – an exception recorded at the distribution counter.
 */
class DistributionException extends Model
{
    protected $fillable = [
        'distribution_session_id', 'household_id', 'token_uid', 'type', 'details',
        'client_uuid', 'offline', 'recorded_by', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => DistributionExceptionType::class,
            'offline' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(DistributionSession::class, 'distribution_session_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
