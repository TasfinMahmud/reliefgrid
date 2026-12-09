<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 9 – append-only trail of a referral (sent, accepted, declined, started, completed, closed, note).
 */
class ReferralEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['referral_id', 'user_id', 'type', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function badgeClass(): string
    {
        return match ($this->type) {
            'referred' => 'bg-warning text-dark',
            'accepted' => 'bg-primary',
            'declined' => 'bg-danger',
            'started' => 'bg-info text-dark',
            'completed' => 'bg-success',
            'closed' => 'bg-secondary',
            default => 'bg-light text-dark border',
        };
    }
}
