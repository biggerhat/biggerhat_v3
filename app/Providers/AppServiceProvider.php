<?php

namespace App\Providers;

use App\Enums\MessageTypeEnum;
use App\Listeners\LogImpersonation;
use App\Support\ReleaseStatus\ReleaseAudience;
use App\Tournaments\Rulesets\RulesetRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Lab404\Impersonate\Events\LeaveImpersonation;
use Lab404\Impersonate\Events\TakeImpersonation;
use Spatie\Activitylog\ActivityLogStatus;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(RulesetRegistry::class, fn () => new RulesetRegistry(
            (array) config('tournaments.rulesets'),
            (string) config('tournaments.default'),
        ));

        $this->app->scoped(ReleaseAudience::class);

        Event::listen(TakeImpersonation::class, [LogImpersonation::class, 'onTake']);
        Event::listen(LeaveImpersonation::class, [LogImpersonation::class, 'onLeave']);

        RedirectResponse::macro('withMessage', function (string $message, ?string $messageTitle = null, ?MessageTypeEnum $messageType = MessageTypeEnum::success) {
            Session::flash('messageType', $messageType->value);
            Session::flash('messageTitle', $messageTitle);
            Session::flash('message', $message);

            return $this;
        });

        Blueprint::macro('dropForeignSafe', function ($args) {
            if (\DB::getDriverName() === 'sqlite') {
                // Do nothing
                /** @see Blueprint::ensureCommandsAreValid */
            } else {
                $this->dropForeign($args);
            }
        });

        if ($this->app->environment('local') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict();

        \App\Support\Search::registerMacros();

        // 30 req/min per IP keeps bots polite. In the test environment we
        // disable the limit entirely — Pest workers fire many API hits in
        // quick succession (card-creator search tests, character API tests),
        // tripping 429s on the 31st call and producing a flaky failure where
        // the response body is the rate-limit error page instead of JSON.
        RateLimiter::for('api', fn (Request $request) => $this->app->environment('testing')
            ? Limit::none()
            : Limit::perMinute(30)->by($request->ip()));

        // The site's own JSON helpers under /api (autocompletes, the card creator, blog embeds) are not the public API, and the pages call them as
        // you type, so the limit is looser than 'api' (a few requests a second) but they are no longer open-ended for a script.
        RateLimiter::for('api-site', fn (Request $request) => $this->app->environment('testing')
            ? Limit::none()
            : Limit::perMinute(180)->by($request->ip()));

        // Advanced Search needs no login and each request can mean many subqueries (see App\Support\Search::filterList()), so it is limited per IP.
        // 60 a minute covers real interactive filtering; the CSV export is heavier and gets less. Off in the tests for the reason above.
        RateLimiter::for('search', fn (Request $request) => $this->app->environment('testing')
            ? Limit::none()
            : Limit::perMinute(60)->by($request->ip()));

        RateLimiter::for('search-export', fn (Request $request) => $this->app->environment('testing')
            ? Limit::none()
            : Limit::perMinute(20)->by($request->ip()));

        // opcodesio/log-viewer authorization gate. Same super_admin bar as
        // Telescope — these are both diagnostics surfaces, not for content
        // creators or other limited roles.
        Gate::define('viewLogViewer', fn ($user) => $user?->hasRole('super_admin') ?? false);

        // If the activity_log table doesn't exist (fresh checkout, migrations
        // not yet run), short-circuit Spatie's logger globally. Otherwise every
        // model save with LogsAdminActivity tries to insert into a missing
        // table and crashes the request. Wrapped in try/catch so the boot
        // path never blocks startup if Schema::hasTable itself fails.
        //
        // Skipped under `php artisan` and tests: console boots before migrations
        // run (RefreshDatabase, `migrate:fresh`), so the boot-time check would
        // permanently disable logging for the whole test/CLI session.
        if (! $this->app->runningInConsole()) {
            try {
                if (! Schema::hasTable('activity_log')) {
                    $this->app->make(ActivityLogStatus::class)->disable();
                }
            } catch (Throwable) {
                // DB unreachable — leave logger in default state.
            }
        }
    }
}
