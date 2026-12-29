<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos of people's shelters (repair verification, Feature 12, and damage grading, Feature 13) are
 * evidence about a household. They live on the private disk and are only handed out by a controller
 * that has checked the policy – never by a public /storage link.
 */
class EvidencePhotos
{
    public static function diskName(): string
    {
        return (string) config('filesystems.evidence_disk', 'local');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    /** Store an upload under the folder and return its path on the private disk. */
    public static function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, self::diskName());
    }

    /** Absolute path for code that has to read the picture (EXIF, the photo model), or null when it is gone. */
    public static function path(string $path): ?string
    {
        return self::disk()->exists($path) ? self::disk()->path($path) : null;
    }

    /** The picture for the browser of a user the caller has already authorised. Never cached by shared caches. */
    public static function response(string $path, ?string $name = null): StreamedResponse
    {
        abort_unless(self::disk()->exists($path), 404);

        return self::disk()->response($path, $name, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
