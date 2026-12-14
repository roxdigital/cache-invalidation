<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Support;

use RoxDigital\CacheInvalidation\CachedUrls;
use RoxDigital\CacheInvalidation\Graph\DependencyGraph;
use Statamic\Facades\URL;
use Throwable;

/**
 * Everything the Control Panel page shows, gathered in one place so the view
 * only has to print it.
 */
final class Overview
{
    /**
     * A global in a layout is read by every page, so an unbounded list would be
     * the whole site. The count is always exact; only the listing is cut.
     */
    public const LIST_LIMIT = 200;

    public function __construct(
        private readonly DependencyGraph $graph,
        private readonly CachedUrls $cached,
        private readonly Inspector $inspector,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(?string $query = null): array
    {
        $query = trim((string) $query);

        $data = [
            'driver' => (string) (config('cache_invalidation.driver') ?: 'sqlite'),
            'query' => $query,
            'limit' => self::LIST_LIMIT,
            'error' => null,
            'stats' => null,
            'result' => null,
        ];

        try {
            $data['stats'] = $this->stats();

            if ($query !== '') {
                $data['result'] = $this->lookup($query);
            }
        } catch (Throwable $e) {
            // An unreachable graph is the thing someone opens this page to find out.
            $data['error'] = $e->getMessage();
        }

        return $data;
    }

    /**
     * @return array{cached: int, tracked: int, untracked: int, tags: int, perPage: float}
     */
    private function stats(): array
    {
        $stats = $this->graph->stats();
        $cached = $this->cached->all();
        // Cached pages the graph knows about. The graph itself can hold more, for
        // pages that have since left the cache; that is what `prune` is for.
        $untracked = $this->graph->untracked($cached);

        return [
            'cached' => count($cached),
            'tracked' => count($cached) - count($untracked),
            'untracked' => count($untracked),
            'tags' => $stats['tags'],
            'perPage' => $stats['urls'] > 0 ? round($stats['rows'] / $stats['urls'], 1) : 0.0,
        ];
    }

    /**
     * A URL or a path asks about a page; anything else asks what a piece of
     * content would clear.
     *
     * @return array<string, mixed>
     */
    private function lookup(string $query): array
    {
        if (str_starts_with($query, 'http://') || str_starts_with($query, 'https://') || str_starts_with($query, '/')) {
            $page = $this->inspector->page(str_starts_with($query, '/') ? URL::makeAbsolute($query) : $query);

            return ['type' => 'page', ...$page, 'groups' => Inspector::group($page['tags'])];
        }

        $item = $this->inspector->item($query);

        if ($item === null) {
            return ['type' => 'unknown'];
        }

        return ['type' => 'item', ...$item];
    }
}
