<?php

declare(strict_types=1);

namespace Modiva\Resources;

use Generator;
use Modiva\Http;

/**
 * Auto-pager. Lazily walks every page of a list endpoint by incrementing
 * `page` until `page >= totalPages`. Endpoints that return a bare `{ data }`
 * (no `meta`) yield a single page.
 *
 * @internal
 */
final class Paginator
{
    /**
     * @param array<string, scalar|null> $query
     * @return Generator<int, array<string, mixed>>
     */
    public static function walk(Http $http, string $path, array $query = []): Generator
    {
        $page = 1;
        while (true) {
            $env = $http->requestEnvelope('GET', $path, [...$query, 'page' => $page]);
            $items = is_array($env['data'] ?? null) ? $env['data'] : [];
            foreach ($items as $item) {
                yield $item;
            }

            $meta = $env['meta'] ?? null;
            $totalPages = is_array($meta) ? (int) ($meta['totalPages'] ?? 0) : 0;
            if (!is_array($meta) || $page >= $totalPages || $items === []) {
                return;
            }
            $page++;
        }
    }
}
