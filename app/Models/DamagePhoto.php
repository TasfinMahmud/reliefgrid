<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Feature 13 – a photograph of the damage, with its location when the picture carries one.
 */
class DamagePhoto extends Model
{
    protected $fillable = ['damage_assessment_id', 'path', 'original_name', 'caption', 'latitude', 'longitude', 'geo_source', 'captured_at', 'features', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'captured_at' => 'datetime',
            'features' => 'array',
        ];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(DamageAssessment::class, 'damage_assessment_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** The picture is private: this address only works for a signed-in user who may view the assessment. */
    public function url(): string
    {
        return route('damage.photos.show', [$this->damage_assessment_id, $this->id]);
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function mapUrl(): string
    {
        return sprintf('https://www.openstreetmap.org/?mlat=%1$.6f&mlon=%2$.6f#map=18/%1$.6f/%2$.6f', $this->latitude, $this->longitude);
    }
}
