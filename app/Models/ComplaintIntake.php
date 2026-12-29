<?php

namespace App\Models;

use App\Enums\IntakeStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 10 – a complaint as it arrived, the triage suggestion and what the reviewer decided.
 */
class ComplaintIntake extends Model
{
    public const CHANNELS = [
        'sms' => 'SMS',
        'hotline' => 'Hotline call',
        'help_desk' => 'Help desk',
        'complaint_box' => 'Complaint box',
        'community_meeting' => 'Community meeting',
        'field_visit' => 'Field visit',
    ];

    public const LANGUAGES = ['bn' => 'Bangla', 'bn-latn' => 'Bangla in Latin letters', 'en' => 'English', 'mixed' => 'Mixed', 'unknown' => 'Unknown'];

    public const URGENCIES = ['critical' => 'Critical', 'high' => 'High', 'normal' => 'Normal', 'low' => 'Low'];

    protected $fillable = [
        'code', 'channel', 'sender', 'raw_text', 'received_at', 'logged_by', 'language', 'suggested_category', 'suggested_urgency', 'sensitive',
        'suggested_block_id', 'confidence', 'analysis', 'repeat_of_id', 'status', 'final_category', 'final_urgency', 'reviewed_by', 'reviewed_at',
        'grievance_id', 'decision_note',
    ];

    protected function casts(): array
    {
        return [
            'status' => IntakeStatus::class,
            'sensitive' => 'boolean',
            'confidence' => 'integer',
            'analysis' => 'array',
            'received_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function loggedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function suggestedBlock(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'suggested_block_id');
    }

    public function repeatOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'repeat_of_id');
    }

    public function repeats(): HasMany
    {
        return $this->hasMany(self::class, 'repeat_of_id');
    }

    /** The Feature 11 grievance opened from this complaint, when that feature is installed. */
    public function grievance(): ?Grievance
    {
        return $this->grievance_id && class_exists(Grievance::class) ? Grievance::find($this->grievance_id) : null;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [IntakeStatus::New->value, IntakeStatus::Reviewed->value]);
    }

    /** Sensitive complaints are for management and the person who logged them. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isManager()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('sensitive', false)->orWhere('logged_by', $user->id));
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function category(): ?string
    {
        return $this->final_category ?? $this->suggested_category;
    }

    public function urgency(): ?string
    {
        return $this->final_urgency ?? $this->suggested_urgency;
    }

    public function categoryLabel(): string
    {
        $c = $this->category();

        return $c ? (config("triage.categories.{$c}.label") ?? ucfirst($c)) : '—';
    }

    public function languageLabel(): string
    {
        return self::LANGUAGES[$this->language] ?? ucfirst($this->language);
    }

    public function isConfident(): bool
    {
        return $this->confidence >= (int) round(100 * (float) config('triage.confident_share'));
    }

    /** A short title for the complaint (first sentence or 90 characters). */
    public function subject(): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $this->raw_text) ?? '');
        $first = preg_split('/(?<=[.!?।])\s+/u', $text, 2)[0] ?? $text;

        return mb_strlen($first) > 90 ? mb_substr($first, 0, 87).'…' : $first;
    }

    public static function nextCode(): string
    {
        return sprintf('CI-%05d', (int) static::max('id') + 1);
    }
}
