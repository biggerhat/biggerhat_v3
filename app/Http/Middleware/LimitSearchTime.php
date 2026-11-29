<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Advanced Search needs no login and builds its query from the URL, so the database gets a time limit for it: MySQL ends a SELECT that runs
 * past it (the planner included, which is where a many-filter query used to spend minutes) and the visitor gets a "too slow, narrow it down"
 * page instead of a connection held for as long as the query takes. The limit is put back afterwards so a long-lived worker does not carry it
 * into the next request. Only MySQL has it; the SQLite the tests use does not need it.
 */
class LimitSearchTime
{
    /** MySQL error 3024: "Query execution was interrupted, maximum statement execution time exceeded". */
    private const MAX_EXECUTION_TIME_EXCEEDED = 3024;

    public function handle(Request $request, Closure $next, int $seconds = 8): Response
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            return $next($request);
        }

        $connection->statement('SET SESSION MAX_EXECUTION_TIME = '.($seconds * 1000));

        try {
            return $next($request);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== self::MAX_EXECUTION_TIME_EXCEEDED) {
                throw $e;
            }

            Log::warning('Advanced Search ran past its time limit', ['path' => $request->path(), 'query_length' => strlen((string) $request->getQueryString()), 'query' => substr((string) $request->getQueryString(), 0, 300)]);

            throw new HttpException(503, 'That search took too long. Try fewer or narrower filters.', $e);
        } finally {
            $connection->statement('SET SESSION MAX_EXECUTION_TIME = 0');
        }
    }
}
