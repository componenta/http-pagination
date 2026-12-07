<?php

declare(strict_types=1);

namespace Componenta\Http;

use Componenta\Stdlib\PaginatorInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class PaginatorUrlBuilder
{
    private int $limit;
    private string $offsetParam;
    private string $limitParam;

    public function __construct(
        private UriInterface $baseUri,
        string $offsetParam = 'offset',
        string $limitParam = 'limit',
        int $defaultLimit = 10,
    ) {
        if ($offsetParam === '' || $limitParam === '') {
            throw new \InvalidArgumentException(
                'Parameter names cannot be empty'
            );
        }

        if ($offsetParam === $limitParam) {
            throw new \InvalidArgumentException(
                'Offset and limit parameter names must be different'
            );
        }

        $this->offsetParam  = $offsetParam;
        $this->limitParam   = $limitParam;
        $this->limit = max(1, $defaultLimit);
    }

    public static function fromRequest(
        ServerRequestInterface $request,
        int                    $defaultLimit = 10,
    ): self {
        return new self($request->getUri(), defaultLimit: $defaultLimit);
    }

    public function nextUrl(PaginatorInterface $paginator): ?string
    {
        $offset = $paginator->nextOffset;

        return $offset !== null
            ? $this->buildUrl($offset, $paginator->limit)
            : null;
    }

    public function prevUrl(PaginatorInterface $paginator): ?string
    {
        $offset = $paginator->prevOffset;

        return $offset !== null
            ? $this->buildUrl($offset, $paginator->limit)
            : null;
    }

    public function pageUrl(int $page, int $limit): string
    {
        $page  = max(1, $page);
        $limit = max(1, $limit);

        return $this->buildUrl(($page - 1) * $limit, $limit);
    }

    public function withBaseUri(UriInterface $uri): self
    {
        return new self(
            $uri,
            $this->offsetParam,
            $this->limitParam,
            $this->limit,
        );
    }

    private function buildUrl(int $offset, int $limit): string
    {
        $updates = [$this->offsetParam => $offset === 0 ? null : $offset, $this->limitParam => $limit];
        $query = $this->baseUri->getQuery();
        if (
            str_contains($query, ';')
            && function_exists('ini_get')
            && str_contains((string) ini_get('arg_separator.input'), ';')
        ) {
            $query = str_replace(';', '&', $query);
        }
        $parts = [];

        foreach ($query === '' ? [] : explode('&', $query) as $part) {
            $name = urldecode(explode('=', $part, 2)[0]);
            if (!array_key_exists($name, $updates)) {
                // Existing array-shaped page controls are replaced by their scalar value.
                $base = str_ends_with($name, ']') ? strstr($name, '[', true) : false;
                if ($base === false || !array_key_exists($base, $updates)) {
                    $parts[] = $part;
                    continue;
                }
                $name = $base;
            }

            if ($updates[$name] !== null) {
                $parts[] = rawurlencode($name) . '=' . $updates[$name];
                $updates[$name] = null;
            }
        }
        foreach ($updates as $name => $value) {
            if ($value !== null) {
                $parts[] = rawurlencode((string) $name) . '=' . $value;
            }
        }

        return (string) $this->baseUri->withQuery(implode('&', $parts));
    }
}
