<?php

declare(strict_types=1);

use Osoobe\DimePay\Support\CursorPage;

/**
 * A fake list call recording every query it gets. Its nth call returns `$pages[n]` (a list
 * of tokens), so `$pages[0]` is for a first page built by hand and is never returned.
 *
 * @param  array<int, array<int, string>>  $pages
 * @param  array<int, array<string, mixed>>  $calls
 */
function fakeLister(array $pages, array &$calls): Closure
{
    $index = 0;

    $list = function (array $params) use (&$list, &$index, $pages, &$calls): CursorPage {
        $calls[] = $params;
        $index++;

        return CursorPage::fromResponse(
            ['data' => array_map(fn ($t) => ['token' => $t], $pages[$index]), 'has_more' => $index < count($pages) - 1],
            fn (array $item) => (object) $item,
            $params,
            $list,
        );
    };

    return $list;
}

it('has no next page when has_more is false', function () {
    $page = CursorPage::fromResponse(['data' => [['token' => 'a']], 'has_more' => false], fn ($i) => $i);

    expect($page->nextPage())->toBeNull()
        ->and($page->autoPaging()->all())->toBe([['token' => 'a']]);
});

it('lists the next page with the same filters and starting_after set to the last token', function () {
    $calls = [];
    $list = fakeLister([['a', 'b'], ['c']], $calls);
    $first = CursorPage::fromResponse(
        ['data' => [['token' => 'a'], ['token' => 'b']], 'has_more' => true],
        fn (array $item) => (object) $item,
        ['currency' => 'JMD', 'limit' => 2],
        $list,
    );

    $next = $first->nextPage();

    expect($calls)->toBe([['currency' => 'JMD', 'limit' => 2, 'starting_after' => 'b']])
        ->and($next?->lastToken())->toBe('c')
        ->and($next?->hasMore)->toBeFalse();
});

it('replaces an earlier starting_after rather than adding a second one', function () {
    $calls = [];
    $list = fakeLister([['x'], ['c']], $calls);
    $page = CursorPage::fromResponse(
        ['data' => [['token' => 'b']], 'has_more' => true],
        fn ($i) => $i,
        ['starting_after' => 'a', 'limit' => 1],
        $list,
    );

    $page->nextPage();

    expect($calls)->toBe([['starting_after' => 'b', 'limit' => 1]]);
});

it('walks every page with autoPaging', function () {
    $calls = [];
    $list = fakeLister([[], ['a', 'b'], ['c', 'd'], ['e']], $calls);
    $first = $list(['limit' => 2]);
    $calls = [];

    $tokens = $first->autoPaging()->map(fn ($item) => $item->token)->all();

    expect($tokens)->toBe(['a', 'b', 'c', 'd', 'e'])
        ->and($calls)->toBe([
            ['limit' => 2, 'starting_after' => 'b'],
            ['limit' => 2, 'starting_after' => 'd'],
        ]);
});

it('fetches later pages only when iteration reaches them', function () {
    $calls = [];
    $list = fakeLister([[], ['a', 'b'], ['c']], $calls);
    $first = $list([]);
    $calls = [];

    expect($first->autoPaging()->first()->token)->toBe('a')
        ->and($calls)->toBe([]);
});

it('refuses to page forward from a list requested with ending_before', function () {
    $page = CursorPage::fromResponse(
        ['data' => [['token' => 'a']], 'has_more' => true],
        fn ($i) => $i,
        ['ending_before' => 'z'],
        fn (array $params) => throw new RuntimeException('should not list'),
    );

    expect(fn () => $page->nextPage())->toThrow(LogicException::class, 'ending_before')
        ->and(fn () => $page->autoPaging()->all())->toThrow(LogicException::class, 'ending_before');
});

it('refuses to page when it was not built by a list call', function () {
    $page = new CursorPage([['token' => 'a']], true);

    expect(fn () => $page->nextPage())->toThrow(LogicException::class);
});

it('stops when has_more is true but the page is empty', function () {
    $page = CursorPage::fromResponse(['data' => [], 'has_more' => true], fn ($i) => $i, [], fn () => throw new RuntimeException('should not list'));

    expect($page->nextPage())->toBeNull()
        ->and($page->autoPaging()->all())->toBe([]);
});

it('stops instead of looping when the next page ends on the same record', function () {
    $calls = 0;
    $list = function (array $params) use (&$list, &$calls): CursorPage {
        $calls++;

        return CursorPage::fromResponse(['data' => [['token' => 'a']], 'has_more' => true], fn ($i) => $i, $params, $list);
    };

    $items = $list([])->autoPaging()->all();

    expect($items)->toBe([['token' => 'a']])
        ->and($calls)->toBe(2);
});
