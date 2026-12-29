<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos of people's shelters (repair verification, Feature 12, and damage grading, Feature 13) are
 * evidence about a household. They live on the private disk and are only handed out by a controller
 * that has checked the policy – never by a public /storage link. A file left in the old public
 * location by an earlier version is moved to the private disk the first time it is needed.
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

    public static function exists(string $path): bool
    {
        return self::bringIn($path);
    }

    /** Absolute path for code that has to read the picture (EXIF, the photo model), or null when it is gone. */
    public static function path(string $path): ?string
    {
        return self::bringIn($path) ? self::disk()->path($path) : null;
    }

    /** The picture for the browser of a user the caller has already authorised. Never cached by shared caches. */
    public static function response(string $path, ?string $name = null): StreamedResponse
    {
        abort_unless(self::bringIn($path), 404);

        return self::disk()->response($path, $name, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** True when the file is on the private disk – after moving it there from the old public location if needed. */
    private static function bringIn(string $path): bool
    {
        if ($path === '' || str_contains($path, '..')) {
            return false;
        }
        if (self::disk()->exists($path)) {
            return true;
        }
        $public = Storage::disk('public');
        if (self::diskName() !== 'public' && $public->exists($path)) {
            self::disk()->writeStream($path, $public->readStream($path));
            $public->delete($path);

            return self::disk()->exists($path);
        }

        return false;
    }
}
