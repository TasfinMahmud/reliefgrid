<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Feature 20 – a donor link. Whoever has the token sees the aggregated report for the stored
 * period (recomputed live) until the link expires or is revoked. Nothing personal is shown.
 */
class ReportShare extends Model
{
    protected $fillable = ['token', 'label', 'block_id', 'period_from', 'period_to', 'created_by', 'expires_at', 'revoked_at', 'views', 'last_viewed_at'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_viewed_at' => 'datetime', 'views' => 'integer'];
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function statusLabel(): string
    {
        return $this->revoked_at ? 'Revoked' : ($this->expires_at->isPast() ? 'Expired' : 'Active');
    }

    public function url(): string
    {
        return route('reports.donor', $this->token);
    }

    public function recordView(): void
    {
        $this->increment('views', 1, ['last_viewed_at' => now()]);
    }

    public static function newToken(): string
    {
        do {
            $token = Str::random(40);
        } while (static::where('token', $token)->exists());

        return $token;
    }
}
