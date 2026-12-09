<?php

namespace App\Models;

use App\Enums\ReferralStatus;
use App\Enums\ReferralUrgency;
use App\Enums\ServiceCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 9 – a person referred to a partner service, with the partner's answer,
 * the service received and the outcome.
 */
class Referral extends Model
{
    protected $fillable = [
        'code', 'partner_service_id', 'household_id', 'block_id', 'grievance_id', 'person_name', 'person_age', 'person_sex', 'contact',
        'urgency', 'reason', 'consent_given', 'consent_recorded_at', 'status', 'referred_by', 'referred_at', 'feedback_due_at',
        'answered_at', 'service_started_at', 'partner_feedback', 'outcome', 'closed_by', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'urgency' => ReferralUrgency::class,
            'status' => ReferralStatus::class,
            'consent_given' => 'boolean',
            'person_age' => 'integer',
            'consent_recorded_at' => 'datetime',
            'referred_at' => 'datetime',
            'feedback_due_at' => 'datetime',
            'answered_at' => 'datetime',
            'service_started_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(PartnerService::class, 'partner_service_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReferralEvent::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** The Feature 11 grievance this referral came from, when that feature is installed. */
    public function grievance(): ?Grievance
    {
        return $this->grievance_id && class_exists(Grievance::class) ? Grievance::find($this->grievance_id) : null;
    }

    public function scopeAwaitingFeedback(Builder $query): Builder
    {
        return $query->whereIn('status', ReferralStatus::awaitingValues());
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->awaitingFeedback()->where('feedback_due_at', '<', now());
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [ReferralStatus::Declined->value, ReferralStatus::Completed->value, ReferralStatus::Closed->value]);
    }

    /** Protection referrals are confidential: management, the person who referred, nobody else. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isManager()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('referred_by', $user->id)
                ->orWhereHas('service', fn (Builder $s) => $s->where('category', '!=', ServiceCategory::Protection->value));
        });
    }

    public function isOverdue(): bool
    {
        return $this->status->awaitsFeedback() && $this->feedback_due_at->isPast();
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function isConfidential(): bool
    {
        return $this->service?->category === ServiceCategory::Protection;
    }

    public static function nextCode(): string
    {
        return sprintf('REF-%05d', (int) static::max('id') + 1);
    }
}
