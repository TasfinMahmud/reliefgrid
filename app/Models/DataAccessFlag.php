<?php

namespace App\Models;

use App\Enums\AccessFlagStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 19 – an access pattern that matched a rule and waits for a manager's decision.
 */
class DataAccessFlag extends Model
{
    protected $fillable = ['code', 'user_id', 'rule', 'window_start', 'window_end', 'records', 'details', 'status', 'detected_at', 'reviewed_by', 'reviewed_at', 'review_note'];

    protected function casts(): array
    {
        return ['window_start' => 'datetime', 'window_end' => 'datetime', 'detected_at' => 'datetime', 'reviewed_at' => 'datetime', 'details' => 'array', 'records' => 'integer', 'status' => AccessFlagStatus::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', AccessFlagStatus::Open->value);
    }

    public function ruleLabel(): string
    {
        return config('access.rules')[$this->rule]['label'] ?? ucfirst(str_replace('_', ' ', $this->rule));
    }

    public function ruleDescription(): string
    {
        $rule = config('access.rules')[$this->rule] ?? [];
        $text = $rule['description'] ?? '';
        foreach ($rule as $k => $v) {
            if (is_scalar($v)) {
                $text = str_replace(':'.$k, (string) $v, $text);
            }
        }

        return $text;
    }

    public function isOpen(): bool
    {
        return $this->status === AccessFlagStatus::Open;
    }

    /** The log rows behind this flag. */
    public function logs(): Builder
    {
        return DataAccessLog::query()->where('user_id', $this->user_id)->between($this->window_start, $this->window_end)
            ->when($this->rule === 'bulk', fn ($q) => $q->where('subject_type', 'Household'))
            ->when($this->rule === 'sensitive_volume', fn ($q) => $q->where('sensitive', true)->where('export', false))
            ->when($this->rule === 'export', fn ($q) => $q->where('export', true))
            ->orderBy('accessed_at');
    }

    public static function nextCode(): string
    {
        return sprintf('AF-%04d', (int) static::max('id') + 1);
    }
}
