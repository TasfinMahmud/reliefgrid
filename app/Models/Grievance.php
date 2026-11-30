<?php

namespace App\Models;

use App\Enums\GrievanceCategory;
use App\Enums\GrievanceStatus;
use App\Enums\GrievanceUrgency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 11 – a complaint followed through assignment, timestamped actions and
 * escalation until a response has been delivered back to the complainant.
 */
class Grievance extends Model
{
    public const CHANNELS = [
        'help_desk' => 'Help desk',
        'hotline' => 'Hotline call',
        'complaint_box' => 'Complaint box',
        'community_meeting' => 'Community meeting',
        'field_visit' => 'Field visit',
        'sms' => 'SMS',
    ];

    public const LANGUAGES = [
        'bn' => 'Bangla',
        'rhg' => 'Rohingya',
        'en' => 'English',
        'other' => 'Other',
    ];

    public const RESPONSE_CHANNELS = [
        'in_person' => 'In person',
        'phone' => 'Phone call',
        'sms' => 'SMS',
        'community_meeting' => 'Community meeting',
        'notice_board' => 'Notice board (anonymous complaint)',
    ];

    protected $fillable = [
        'code', 'channel', 'language', 'category', 'urgency', 'subject', 'description', 'household_id', 'block_id',
        'anonymous', 'complainant_name', 'complainant_contact', 'status', 'received_by', 'received_at', 'due_at',
        'assigned_to', 'assigned_at', 'escalation_level', 'escalated_at', 'response_text', 'response_channel',
        'response_delivered_at', 'response_recorded_by', 'closed_by', 'closed_at', 'closure_note',
    ];

    protected function casts(): array
    {
        return [
            'category' => GrievanceCategory::class,
            'urgency' => GrievanceUrgency::class,
            'status' => GrievanceStatus::class,
            'anonymous' => 'boolean',
            'escalation_level' => 'integer',
            'received_at' => 'datetime',
            'due_at' => 'datetime',
            'assigned_at' => 'datetime',
            'escalated_at' => 'datetime',
            'response_delivered_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function responseRecordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'response_recorded_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(GrievanceAction::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Cases still waiting for a response. */
    public function scopeAwaitingResponse(Builder $query): Builder
    {
        return $query->whereIn('status', GrievanceStatus::awaitingResponse());
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->awaitingResponse()->where('due_at', '<', now());
    }

    /** Hide sensitive cases from staff who are not involved. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isManager()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->whereNotIn('category', GrievanceCategory::sensitiveValues())
                ->orWhere('assigned_to', $user->id)
                ->orWhere('received_by', $user->id);
        });
    }

    public function isOverdue(): bool
    {
        return in_array($this->status->value, GrievanceStatus::awaitingResponse(), true) && $this->due_at->isPast();
    }

    public function isClosed(): bool
    {
        return $this->status === GrievanceStatus::Closed;
    }

    public function complainantLabel(): string
    {
        if ($this->anonymous) {
            return 'Anonymous';
        }

        return $this->complainant_name ?: ($this->household?->head_name ?? '—');
    }

    public static function nextCode(): string
    {
        return sprintf('GRV-%05d', ((int) static::max('id')) + 1);
    }
}
