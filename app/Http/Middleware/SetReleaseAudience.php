<?php

namespace App\Http\Middleware;

use App\Support\ReleaseStatus\ReleaseAudience;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells the release-status scope who is asking. It must run before route model binding (see bootstrap/app.php), so a Beta row is a 404
 * for anyone who may not see it. Pass `public` (`SetReleaseAudience::class.':public'`) for routes that never have a signed-in user.
 * The audience is cleared again in terminate() so nothing leaks into later work in the same process (queue, tests). The first request to
 * set it wins, so an internal sub-request cannot change who is asking.
 */
class SetReleaseAudience
{
    public function __construct(private readonly ReleaseAudience $audience) {}

    public function handle(Request $request, Closure $next, string $mode = 'auto'): Response
    {
        // First one wins. Some routes re-dispatch an internal sub-request (`Route::dispatch(Request::create(...))`), and that new request has
        // no session or user: letting it run again would swap a tester's audience for the public one halfway through.
        if ($this->audience->isRestricted()) {
            return $next($request);
        }

        $user = $mode === 'public' ? null : $request->user();
        $this->audience->restrictTo($user, $request->is('admin', 'admin/*'));

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->audience->reset();
    }
}
