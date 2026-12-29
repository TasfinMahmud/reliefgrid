<?php

namespace App\Models;

use App\Models\Concerns\HasRecordCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Feature 8 – a partner organisation (NGO, UN agency, government office, community group)
 * that runs services households can be referred to.
 */
class Partner extends Model
{
    use HasRecordCode;

    public const CODE_FORMAT = 'PRT-%03d';

    public const TYPES = [
        'ngo' => 'NGO',
        'un' => 'UN agency',
        'government' => 'Government',
        'community' => 'Community organisation',
        'private' => 'Private provider',
    ];

    protected $fillable = ['code', 'name', 'type', 'focal_name', 'focal_phone', 'focal_email', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function services(): HasMany
    {
        return $this->hasMany(PartnerService::class)->orderBy('category')->orderBy('name');
    }

    public function activeServices(): HasMany
    {
        return $this->services()->active();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
