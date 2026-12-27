<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Route;

/**
 * Feature 19 – one logged page view of a personal record. Only the record's code is stored.
 */
class DataAccessLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'route', 'action', 'subject_type', 'subject_id', 'subject_label', 'sensitive', 'export', 'ip', 'accessed_at'];

    protected function casts(): array
    {
        return ['sensitive' => 'boolean', 'export' => 'boolean', 'accessed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeBetween(Builder $query, $from, $to): Builder
    {
        return $query->whereBetween('accessed_at', [$from, $to]);
    }

    public function scopeSensitive(Builder $query): Builder
    {
        return $query->where('sensitive', true);
    }

    /** The subject as "Household HH-000012". */
    public function subject(): string
    {
        if (! $this->subject_type) {
            return '—';
        }

        return trim($this->subject_type.' '.($this->subject_label ?? '#'.$this->subject_id));
    }

    /** Link to the record, when its page exists. */
    public function subjectUrl(): ?string
    {
        if (! $this->subject_id || ! Route::has($this->route) || str_contains($this->route, 'export')) {
            return null;
        }
        try {
            return route($this->route, [$this->subject_id]);
        } catch (\Throwable) {
            return null;
        }
    }
}
