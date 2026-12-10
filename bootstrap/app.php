<?php

use App\Http\Middleware\AllowBetaForGameParticipants;
use App\Http\Middleware\ApiGuard;
use App\Http\Middleware\EnsureHasAdminPermission;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetReleaseAudience;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function () {
            Route::prefix('api/v1')
                ->name('api.v1.')
                ->middleware(['throttle:api', ApiGuard::class, SetReleaseAudience::class.':public', SubstituteBindings::class])
                ->group(base_path('routes/api_v1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // cookie_consent is written client-side as a plaintext cookie by
        // useCookieConsent, so it must be excepted from encryption — otherwise
        // EncryptCookies fails to decrypt it and the server reads it as null,
        // leaving the Analytics consent-mode default permanently 'denied'.
        // routes/api.php is required from web.php, so it runs under the web group's CSRF check.
        // The Discord bot authenticates with a bearer secret instead and has no session/token.
        $middleware->validateCsrfTokens(except: ['api/bot/heartbeat']);

        $middleware->encryptCookies(except: ['appearance', 'theme', 'text_size', 'preferred_game_system', 'cookie_consent']);

        // Global, so 404s, the JSON API and /up get the headers as well as web pages.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            SetReleaseAudience::class,
            AllowBetaForGameParticipants::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Before route model binding, so a Beta row is a 404 for anyone who may not see it.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SetReleaseAudience::class);

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'admin.any' => EnsureHasAdminPermission::class,
            'throttle' => \App\Http\Middleware\ThrottlePerRoute::class,
            'tracked.game' => \App\Http\Middleware\EnsureTrackedGame::class,
            'search.time' => \App\Http\Middleware\LimitSearchTime::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
