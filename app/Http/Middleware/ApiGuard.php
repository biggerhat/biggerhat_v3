<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards for the public `/api/v1` surface, applied to the whole group.
 *
 * - A query value that is an array (`?search[]=a`) never means anything here and made the controllers throw a TypeError (a 500); it is a 422.
 * - `per_page` below 1 (or not a number) made the paginator throw, so it falls back to each endpoint's default. The upper cap stays in each
 *   controller.
 * - A successful read is told it may be cached: reference data changes a few times a week, so five minutes for browsers and a CDN. What
 *   people publish themselves (crews, games, companies, garrisons) and can take down again gets one minute.
 */
class ApiGuard
{
    private const REFERENCE_MAX_AGE = 300;

    private const USER_CONTENT_MAX_AGE = 60;

    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->query() as $key => $value) {
            if (is_array($value)) {
                return response()->json(['message' => "The \"{$key}\" parameter must be a single value."], 422);
            }
        }

        if ($request->query->has('per_page') && (! is_numeric($request->query('per_page')) || (int) $request->query('per_page') < 1)) {
            $request->query->remove('per_page');
        }

        $response = $next($request);

        if ($request->isMethodCacheable() && $response->isSuccessful() && ! $response->headers->has('Set-Cookie')) {
            $userContent = $request->is('api/v1/crews*', 'api/v1/games*', 'api/v1/tos/companies*', 'api/v1/tos/garrisons*');
            $response->headers->set('Cache-Control', 'public, max-age='.($userContent ? self::USER_CONTENT_MAX_AGE : self::REFERENCE_MAX_AGE));
        }

        return $response;
    }
}
