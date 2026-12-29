<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Where the optional ML service is, with a short memory of it being unreachable: after a
 * connection that failed, the features go straight to their own rules for a minute instead of
 * waiting for the connection to fail again on every request (on Windows a refused local
 * connection takes about two seconds).
 */
class MlService
{
    private const UNREACHABLE = 'ml-service:unreachable';

    /** The base address to call, or null when no service is configured or it was just found unreachable. */
    public static function url(): ?string
    {
        $url = trim((string) config('ml.url'));
        if ($url === '' || rescue(fn () => Cache::has(self::UNREACHABLE), false, false)) {
            return null;
        }

        return rtrim($url, '/');
    }

    /** Tell the link that a call failed. Only a failed connection pauses it; an error answer does not. */
    public static function failed(Throwable $e): void
    {
        if ($e instanceof ConnectionException) {
            rescue(fn () => Cache::put(self::UNREACHABLE, true, now()->addSeconds((int) config('ml.retry_after', 60))), null, false);
        }
    }

    /** Try the service again on the next call instead of waiting for the pause to end. */
    public static function retry(): void
    {
        rescue(fn () => Cache::forget(self::UNREACHABLE), null, false);
    }
}
