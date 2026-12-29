<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * List pages read their filters, search box and page number from the query string, always as single
 * short values. A link that carries something else (?status[]=x, a search term of thousands of
 * characters) is not an error worth a failure page: the malformed part is dropped or shortened and the
 * page is shown as if it had not been sent. Typed values (dates, ids) are still validated by the page.
 */
class NormaliseQueryString
{
    public const MAX_LENGTH = 255;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            foreach ($request->query->all() as $key => $value) {
                if (is_array($value)) {
                    $request->query->remove($key);
                } elseif (is_string($value) && mb_strlen($value) > self::MAX_LENGTH) {
                    $request->query->set($key, mb_substr($value, 0, self::MAX_LENGTH));
                }
            }
        }

        return $next($request);
    }
}
