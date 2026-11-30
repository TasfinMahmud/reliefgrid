<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 11 – one timestamped entry in a grievance's trail. Entries are never
 * edited; a null user means the system acted (automatic escalation).
 */
class GrievanceAction extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'received' => ['Received', 'bg-secondary'],
        'assigned' => ['Assigned', 'bg-info text-dark'],
        'reassigned' => ['Reassigned', 'bg-info text-dark'],
        'action' => ['Action taken', 'bg-primary'],
        'note' => ['Note', 'bg-light text-dark border'],
        'escalated' => ['Escalated', 'bg-danger'],
        'response_recorded' => ['Response delivered', 'bg-warning text-dark'],
        'closed' => ['Closed', 'bg-success'],
        'reopened' => ['Reopened', 'bg-dark'],
    ];

    protected $fillable = ['grievance_id', 'user_id', 'type', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function grievance(): BelongsTo
    {
        return $this->belongsTo(Grievance::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? ucfirst($this->type);
    }

    public function badgeClass(): string
    {
        return self::TYPES[$this->type][1] ?? 'bg-secondary';
    }
}
