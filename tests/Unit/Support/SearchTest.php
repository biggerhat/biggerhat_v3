<?php

use App\Support\Search;

test('wraps plain input in % wildcards', function () {
    expect(Search::wildcardLike('damage'))->toBe('%damage%');
});

test('translates user * to SQL %', function () {
    expect(Search::wildcardLike('remove * token'))->toBe('%remove % token%');
});

test('escapes literal SQL wildcard characters from user input', function () {
    expect(Search::wildcardLike('100%'))->toBe('%100\\%%');
    expect(Search::wildcardLike('a_b'))->toBe('%a\\_b%');
});

test('escapes backslashes before translating wildcards', function () {
    // A literal backslash from the user must not be allowed to escape our own escapes.
    expect(Search::wildcardLike('a\\b'))->toBe('%a\\\\b%');
});

test('empty input produces a match-all pattern', function () {
    expect(Search::wildcardLike(''))->toBe('%%');
});

test('apostrophes of every kind are dropped from typed text', function () {
    expect(Search::pattern("this action's damage"))->toBe('%this actions damage%')
        ->and(Search::pattern('this action’s damage'))->toBe('%this actions damage%')
        ->and(Search::pattern('this action‘s *'))->toBe('%this actions %%');
});

test('filterList splits, trims and drops empty values', function () {
    expect(Search::filterList(' a, b ,,c,'))->toBe(['a', 'b', 'c']);
    expect(Search::filterList(null))->toBe([])->and(Search::filterList(''))->toBe([]);
});

test('filterList counts a repeated value once', function () {
    expect(Search::filterList('a,b,a,a,b'))->toBe(['a', 'b']);
});

test('filterList stops at the most values allowed', function () {
    $raw = implode(',', array_map(fn ($i) => "k{$i}", range(1, 500)));

    expect(Search::filterList($raw))->toHaveCount(Search::MAX_FILTER_VALUES)->and(Search::filterList($raw, 3))->toBe(['k1', 'k2', 'k3']);
});

test('filterList drops a value too long to be a slug', function () {
    expect(Search::filterList('ok,'.str_repeat('x', Search::MAX_VALUE_LENGTH + 1).',fine'))->toBe(['ok', 'fine']);
    expect(Search::filterList(str_repeat('x', Search::MAX_VALUE_LENGTH)))->toHaveCount(1);
});

test('filterList treats a non-string value as nothing', function () {
    // ?keyword[]=a arrives as an array; explode() on it used to be a 500.
    expect(Search::filterList(['a', 'b']))->toBe([]);
});
