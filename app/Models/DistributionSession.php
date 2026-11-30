<?php

namespace App\Models;

use App\Enums\DistributionSessionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 3 – one distribution day at one point for one active assistance cycle.
 *
 * While the session is open, counter staff scan household tokens, the
 * entitlement is verified and every handover is recorded as an issuance
 * (which writes `issue` entries to the Feature 5 stock ledger).
 */
class DistributionSession extends Model
{
    protected $fillable = [
        'code', 'distribution_point_id', 'assistance_cycle_id', 'warehouse_id', 'session_date', 'status',
        'opened_by', 'opened_at', 'closed_by', 'closed_at', 'closing_notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => DistributionSessionStatus::class,
            'session_date' => 'date',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function point(): BelongsTo
    {
        return $this->belongsTo(DistributionPoint::class, 'distribution_point_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(AssistanceCycle::class, 'assistance_cycle_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function issuances(): HasMany
    {
        return $this->hasMany(DistributionIssuance::class)->orderByDesc('issued_at')->orderByDesc('id');
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(DistributionException::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', DistributionSessionStatus::Open->value);
    }

    public function isOpen(): bool
    {
        return $this->status === DistributionSessionStatus::Open;
    }

    public static function nextCode(): string
    {
        return sprintf('DS-%05d', ((int) static::max('id')) + 1);
    }
}
