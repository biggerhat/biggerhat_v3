<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * `throttle:N,M` with no prefix shares ONE counter per user across every route that uses it, so a busy route (board
 * drags, marker saves) used up the allowance of every other (clicking a model answered 429). This gives each route its
 * own counter by defaulting the prefix to the route's name. Named limiters (`throttle:api`) and an explicit prefix
 * (`throttle:240,1,fate`, which deliberately shares a bucket across a group) are left alone.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = ''): Response
    {
        if ($prefix === '' && is_numeric($maxAttempts)) {
            $prefix = (string) ($request->route()?->getName() ?? $request->route()?->uri() ?? '');

            return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
        }

        // Named limiters key off the argument count, so pass exactly what we were given.
        return parent::handle($request, $next, ...array_slice(func_get_args(), 2));
    }
}
