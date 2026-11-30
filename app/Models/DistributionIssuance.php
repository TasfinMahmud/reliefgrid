<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 3 – one household collection at the counter.
 *
 * `client_uuid` is generated on the counter device for every handover, so an
 * offline write that is replayed twice is recognised and never issued twice.
 */
class DistributionIssuance extends Model
{
    protected $fillable = [
        'distribution_session_id', 'household_id', 'token_id', 'client_uuid', 'issued_by',
        'issued_at', 'synced_at', 'offline', 'proxy_name', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'synced_at' => 'datetime',
            'offline' => 'boolean',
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

    public function token(): BelongsTo
    {
        return $this->belongsTo(Token::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DistributionIssuanceLine::class);
    }
}
