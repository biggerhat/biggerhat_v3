<?php

use App\Http\Middleware\LimitSearchTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

// MAX_EXECUTION_TIME is MySQL's; these run in the CI job that uses MySQL (scripts/test-mysql.sh), the SQLite tests have nothing to limit.

it('passes the request straight through where the database has no time limit', function () {
    if (DB::connection()->getDriverName() === 'mysql') {
        $this->markTestSkipped('The pass-through is for databases without MAX_EXECUTION_TIME.');
    }

    $response = (new LimitSearchTime)->handle(Request::create('/advanced'), fn () => new Response('ok'));

    expect($response->getContent())->toBe('ok');
});

it('ends a search that runs past the limit with a "too slow" page and puts the limit back', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('MAX_EXECUTION_TIME is MySQL only.');
    }

    $heavy = fn () => DB::select('select count(*) from information_schema.columns a, information_schema.columns b, information_schema.columns c');

    expect(fn () => (new LimitSearchTime)->handle(Request::create('/advanced?keyword=x'), $heavy, 1))
        ->toThrow(HttpException::class, 'That search took too long');

    expect((int) DB::selectOne('select @@session.max_execution_time as t')->t)->toBe(0);
});

it('leaves other database errors alone', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('MAX_EXECUTION_TIME is MySQL only.');
    }

    expect(fn () => (new LimitSearchTime)->handle(Request::create('/advanced'), fn () => DB::select('select * from no_such_table')))
        ->toThrow(Illuminate\Database\QueryException::class);
});

it('gives the Advanced Search pages both limits', function () {
    foreach (['search.view', 'search.export', 'tos.search', 'tos.search.export'] as $name) {
        $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

        expect($middleware)->toContain('search.time')->and(collect($middleware)->contains(fn ($m) => str_starts_with($m, 'throttle:search')))->toBeTrue();
    }
});
