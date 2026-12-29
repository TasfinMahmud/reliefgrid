<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Human-readable record codes (HH-000123, GRV-00042 …) derived from the row's own id.
 *
 * A code used to be "highest id + 1", read before the insert – two people saving at the same moment
 * could be handed the same code and one of them got an error. Now the row is inserted with a short
 * random placeholder and receives its code from the id the database gave it, inside the same
 * transaction, so two rows can never share one. A code passed explicitly (imports, tests) is kept.
 *
 * A model using this trait defines:  public const CODE_FORMAT = 'GRV-%05d';
 */
trait HasRecordCode
{
    protected static function bootHasRecordCode(): void
    {
        static::creating(function (Model $model) {
            if (blank($model->getAttribute('code'))) {
                $model->setAttribute('code', '~'.Str::random(7));
            }
        });

        static::created(function (Model $model) {
            if (str_starts_with((string) $model->getAttribute('code'), '~')) {
                $model->setAttribute('code', static::codeFor((int) $model->getKey()));
                $model->saveQuietly();
            }
        });
    }

    public static function codeFor(int $id): string
    {
        return sprintf(static::CODE_FORMAT, $id);
    }

    /** The code the next record will most likely get – for display only; the real one is fixed when the row is saved. */
    public static function nextCode(): string
    {
        return static::codeFor((int) static::max('id') + 1);
    }
}
