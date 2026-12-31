<?php

declare(strict_types=1);

use Componenta\Http\PaginatorUrlBuilder;
use Componenta\Http\ResourcePaginator;
use Componenta\Stdlib\Paginator;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Uri;
use Symfony\Component\Process\Process;

it('rejects empty or identical page control names', function (string $offset, string $limit, string $reason): void {
    expect(fn () => new PaginatorUrlBuilder(new Uri('/items'), $offset, $limit))
        ->toThrow(InvalidArgumentException::class, $reason);
})->with([
    'empty offset' => ['', 'limit', 'Parameter names cannot be empty'],
    'empty limit' => ['offset', '', 'Parameter names cannot be empty'],
    'same name' => ['cursor', 'cursor', 'Offset and limit parameter names must be different'],
]);

it('keeps filters and appends numeric page control names as strings', function (): void {
    $links = new PaginatorUrlBuilder(new Uri('/items?tag=books&flag'), offsetParam: '0', limitParam: '1');

    expect($links->pageUrl(3, 5))->toBe('/items?tag=books&flag&0=10&1=5')
        ->and($links->pageUrl(1, 5))->toBe('/items?tag=books&flag&1=5');
});

it('rejects page offsets that cannot be represented as integers', function (): void {
    $links = new PaginatorUrlBuilder(new Uri('/items'));
    $last = intdiv(PHP_INT_MAX, 2) + 1;

    expect($links->pageUrl($last, 2))->toBe('/items?offset=' . (PHP_INT_MAX - 1) . '&limit=2')
        ->and($links->pageUrl(2, PHP_INT_MAX))->toBe('/items?offset=' . PHP_INT_MAX . '&limit=' . PHP_INT_MAX)
        ->and(fn () => $links->pageUrl($last + 1, 2))->toThrow(OverflowException::class);
});

it('removes page controls with leading spaces decoded by PHP', function (): void {
    $links = new PaginatorUrlBuilder(new Uri('/items?offset=9&limit=7&%20offset=8&+limit%5B%5D=6&sort=desc'));
    $first = $links->pageUrl(1, 2);
    parse_str((string) parse_url($first, PHP_URL_QUERY), $params);

    expect($params)->toBe(['limit' => '2', 'sort' => 'desc'])
        ->and($links->pageUrl(3, 2))->toBe('/items?offset=4&limit=2&sort=desc');
});

it('builds links without dropping unrelated query parameters or mutating the request', function (): void {
    $request = new ServerRequest('GET', 'https://example.test/items?sort=name%20asc&offset=10&limit=10');
    $links = PaginatorUrlBuilder::fromRequest($request);
    $secondPage = new Paginator(['entry'], limit: 10, offset: 10, totalCount: 25);

    expect($links->prevUrl($secondPage))->toBe('https://example.test/items?sort=name%20asc&limit=10')
        ->and($links->nextUrl($secondPage))->toBe('https://example.test/items?sort=name%20asc&offset=20&limit=10')
        ->and($links->nextUrl(new Paginator(['last'], limit: 10, offset: 20, totalCount: 25)))->toBeNull()
        ->and($request->getUri()->getQuery())->toBe('sort=name%20asc&offset=10&limit=10');
});

it('preserves duplicate filters and encoded query keys when rewriting the page controls', function (): void {
    $base = new Uri('https://example.test/items?tag=a&tag=b&view.mode=full&flag&%6Fffset=10&limit=10#results');
    $links = new PaginatorUrlBuilder($base);

    expect($links->pageUrl(3, 10))->toBe(
        'https://example.test/items?tag=a&tag=b&view.mode=full&flag&offset=20&limit=10#results',
    );
    expect($links->pageUrl(1, 10))->toBe(
        'https://example.test/items?tag=a&tag=b&view.mode=full&flag&limit=10#results',
    );
});

it('follows PHP query separators when changing page controls', function (string $separators, array $expected): void {
    // PHP configures arg_separator.input when the process starts.
    $process = new Process([PHP_BINARY, '-d', "arg_separator.input=$separators", __DIR__ . '/fixtures/separators.php']);

    expect(json_decode($process->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR))->toBe($expected);
})->with([
    'ampersand' => ['&', [
        ['/items?category=history%3Bfiction;offset=10&limit=5', ['category' => 'history;fiction;offset=10', 'limit' => '5']],
        ['/items?limit=5', ['limit' => '5']],
    ]],
    'ampersand and semicolon' => ['&;', [
        ['/items?category=history%3Bfiction&limit=5', ['category' => 'history;fiction', 'limit' => '5']],
        ['/items?category=books&limit=5', ['category' => 'books', 'limit' => '5']],
    ]],
    'semicolon' => [';', [
        ['/items?category=history%3Bfiction;limit=5', ['category' => 'history;fiction', 'limit' => '5']],
        ['/items?category=books&limit=5;limit=5', ['category' => 'books&limit=5', 'limit' => '5']],
    ]],
]);

it('uses copied custom page controls and replaces their old array forms without rewriting filters', function (): void {
    $links = new PaginatorUrlBuilder(new Uri('/old'), offsetParam: 'skip', limitParam: 'take');
    $updated = $links->withBaseUri(new Uri('/items?skip%5Bx%5D=1&tag%5B%5D=a&take%5B%5D=2'));

    expect($updated->pageUrl(2, 4))->toBe('/items?skip=4&tag%5B%5D=a&take=4')
        ->and($updated->pageUrl(0, 0))->toBe('/items?tag%5B%5D=a&take=1')
        ->and($links->pageUrl(1, 4))->toBe('/old?take=4');
});

it('preserves the default field order and the full result keys on the last page', function (): void {
    $paginator = new Paginator([42 => 'last'], limit: 3, offset: 6, totalCount: 7);
    $uri = new Uri('/items?sort=asc');

    expect((new ResourcePaginator($paginator, $uri))->toArray())->toBe([
        'count' => 7,
        'prev' => '/items?sort=asc&offset=3&limit=3',
        'next' => null,
        'range' => [7, 7],
        'page' => 3,
        'results' => [42 => 'last'],
    ])->and((new ResourcePaginator($paginator, $uri, ['unknown', 'count']))->toArray())
        ->toBe(['unknown' => null, 'count' => 7]);
});

it('serializes only the requested paginator fields with the correct first-page boundaries', function (): void {
    $resource = new ResourcePaginator(
        new Paginator(['one', 'two'], limit: 2, totalCount: 5),
        new Uri('https://example.test/items?category=books'),
        ['prev', 'next', 'page', 'range', 'results'],
    );

    expect($resource->toArray())->toBe([
        'prev' => null,
        'next' => 'https://example.test/items?category=books&offset=2&limit=2',
        'page' => 1,
        'range' => [1, 2],
        'results' => ['one', 'two'],
    ]);
});
