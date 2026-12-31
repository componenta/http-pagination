<?php

declare(strict_types=1);

use Componenta\Http\PaginatorUrlBuilder;
use Nyholm\Psr7\Uri;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$queries = [
    'category=history%3Bfiction;offset=10&limit=5',
    'offset=10;category=books&limit=5',
];
$results = [];

foreach ($queries as $query) {
    $builder = new PaginatorUrlBuilder(new Uri('/items?' . $query));
    $url = $builder->pageUrl(1, 5);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $parameters);
    $results[] = [$url, $parameters];
}

echo json_encode($results, JSON_THROW_ON_ERROR);
