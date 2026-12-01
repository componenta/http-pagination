<?php

declare(strict_types=1);

use Componenta\Http\PaginatorUrlBuilder;
use Componenta\Http\ResourcePaginator;
use Componenta\Stdlib\Paginator;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Uri;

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

it('uses copied custom page controls and replaces their old array forms without rewriting filters', function (): void {
    $links = new PaginatorUrlBuilder(new Uri('/old'), offsetParam: 'skip', limitParam: 'take');
    $updated = $links->withBaseUri(new Uri('/items?skip%5Bx%5D=1&tag%5B%5D=a&take%5B%5D=2'));

    expect($updated->pageUrl(2, 4))->toBe('/items?skip=4&tag%5B%5D=a&take=4')
        ->and($updated->pageUrl(0, 0))->toBe('/items?tag%5B%5D=a&take=1')
        ->and($links->pageUrl(1, 4))->toBe('/old?take=4');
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
