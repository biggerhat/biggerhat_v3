<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

class Search
{
    /**
     * The apostrophe look-alikes: ' ’ ‘ ‛ ` ´ ʼ ʹ ′ and the full-width form. Card text uses the typographic one (U+2019) while people type a plain
     * one, or none, so a search ignores all of them on both sides. The JavaScript twin is resources/js/lib/searchText.ts (keep the lists in step).
     */
    public const APOSTROPHES = ["'", "\u{2019}", "\u{2018}", "\u{201B}", '`', "\u{00B4}", "\u{02BC}", "\u{02B9}", "\u{2032}", "\u{FF07}"];

    /** The most values of one comma-separated filter that are used; real searches pick a handful. */
    public const MAX_FILTER_VALUES = 30;

    /** The longest single filter value (a slug or a name) that is used. */
    public const MAX_VALUE_LENGTH = 100;

    /**
     * The most "must have all of these" clauses that may each be their own subquery. MySQL plans every one of them as a join, and the planning
     * time grows so fast that 8 of them kept a 60-row table busy for 20 seconds. Anything that can be answered by ONE subquery (see
     * {@see whereHasAll()}) is, and what cannot is held to this many.
     */
    public const MAX_AND_CLAUSES = 4;

    /**
     * A comma-separated filter value (`?keyword=a,b,c`) as a short list of distinct, trimmed values.
     *
     * Advanced Search reads these straight off the query string, and each value used to become its own `whereHas()` subquery. One request with
     * a few hundred values, or a multi-paragraph string in place of a slug, made a query MySQL took minutes to plan, which once held a
     * connection for days and blocked a migration behind it. Real values are short and few, so the limits are far beyond any real use: a
     * value over {@see MAX_VALUE_LENGTH} is dropped, the list stops at {@see MAX_FILTER_VALUES}, and repeats count once. Anything that is not a
     * string (`?keyword[]=a`) is nothing.
     *
     * @return array<int, string>
     */
    public static function filterList(mixed $raw, int $maxCount = self::MAX_FILTER_VALUES, int $maxLength = self::MAX_VALUE_LENGTH): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $values = [];
        foreach (explode(',', $raw) as $value) {
            $value = trim($value);
            if ($value === '' || mb_strlen($value) > $maxLength || in_array($value, $values, true)) {
                continue;
            }
            $values[] = $value;
            if (count($values) >= $maxCount) {
                break;
            }
        }

        return $values;
    }

    /**
     * "Has every one of these" as a single subquery: the model has at least as many matching rows in the relation as there are values. The
     * obvious way, one whereHas() per value, makes MySQL plan one join per value, which is what stops working at about 8 values. The values
     * must be distinct and the column unique per relation (a slug is), so a matching row is a different value each time.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<*>  $query
     * @param  array<int, string>  $values
     */
    public static function whereHasAll($query, string $relation, string $column, array $values): void
    {
        if ($values === []) {
            return;
        }

        $query->whereHas($relation, fn ($q) => $q->whereIn($column, $values), '>=', count($values));
    }

    /** The text with its apostrophes taken out: "this action’s damage" -> "this actions damage". */
    public static function stripApostrophes(string $input): string
    {
        return str_replace(self::APOSTROPHES, '', $input);
    }

    /**
     * A column as the search sees it: the column with every apostrophe removed in SQL. Use it only with {@see pattern()}, which strips the
     * typed text the same way, so "action's", "action’s" and "actions" all meet. (Both MySQL and SQLite have REPLACE.)
     */
    public static function column(string $column): Expression
    {
        $sql = DB::connection()->getQueryGrammar()->wrap($column);
        foreach (self::APOSTROPHES as $mark) {
            $sql = 'REPLACE('.$sql.", '".str_replace("'", "''", $mark)."', '')";
        }

        return DB::raw($sql);
    }

    /** The LIKE pattern for typed text, to go with {@see column()}: apostrophes dropped, `*` a wildcard, `%` `_` `\` literal. */
    public static function pattern(string $input): string
    {
        return self::wildcardLike(self::stripApostrophes($input));
    }

    /** Add `whereSearch` / `orWhereSearch` to the query builders (called once from the AppServiceProvider). */
    public static function registerMacros(): void
    {
        \Illuminate\Database\Query\Builder::macro('whereSearch', function (string $column, mixed $input, string $boolean = 'and') {
            /** @var \Illuminate\Database\Query\Builder $this */
            return $this->where(Search::column($column), 'LIKE', Search::pattern((string) $input), $boolean);
        });
        \Illuminate\Database\Query\Builder::macro('orWhereSearch', function (string $column, mixed $input) {
            /** @var \Illuminate\Database\Query\Builder $this */
            return $this->whereSearch($column, $input, 'or');
        });
    }

    /**
     * Turn a user search string into a SQL LIKE pattern with `*` as a
     * user-facing wildcard. Any `%` / `_` / `\` the user typed are
     * escaped first so a query like `100%` doesn't accidentally match
     * everything; the user's `*` then becomes the SQL `%` wildcard.
     *
     * Returns a `%query%` pattern (i.e. always substring-anchored).
     *
     * Always feed the result to a parameterized binding (the normal
     * Eloquent `where('col', 'LIKE', $pattern)` does this), never
     * string-concat into raw SQL.
     */
    public static function wildcardLike(string $input): string
    {
        // Backslash first or it eats the escapes we add next.
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $input);

        return '%'.str_replace('*', '%', $escaped).'%';
    }
}
