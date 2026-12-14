<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Support;

use RoxDigital\CacheInvalidation\CachedUrls;
use RoxDigital\CacheInvalidation\Graph\DependencyGraph;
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
        private readonly Relations $relations,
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
            'examples' => [],
            'result' => null,
        ];

        try {
            $data['stats'] = $this->stats();
            $data['examples'] = $this->examples();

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
     * A few real pages to try, so the box is not an empty guessing game: the
     * shortest cached paths are the ones an editor recognises.
     *
     * @return list<string>
     */
    private function examples(): array
    {
        $paths = collect($this->cached->all())
            ->map(fn (string $url): string => (string) (parse_url($url, PHP_URL_PATH) ?: '/'))
            ->unique()
            ->sortBy(fn (string $path): int => strlen($path))
            ->take(3)
            ->values()
            ->all();

        return $paths;
    }

    /**
     * A URL or a path asks about a page; anything else asks what a piece of
     * content would clear. A bare `diensten/audit` is both shapes at once — a
     * path without its leading slash — so what is not content is tried as a page.
     *
     * @return array<string, mixed>
     */
    private function lookup(string $query): array
    {
        if (! Inspector::looksLikePage($query) && ($item = $this->inspector->item($query)) !== null) {
            return ['type' => 'item', ...$item];
        }

        $page = $this->inspector->page($query);

        // A bare word that is neither content nor a page the graph has heard of
        // is a typo, not an empty page.
        if (! Inspector::looksLikePage($query) && $page['tags'] === [] && ! $page['cached']) {
            return ['type' => 'unknown'];
        }

        return ['type' => 'page', ...$page, 'groups' => $this->groups($page['tags'])];
    }

    /**
     * A page's dependencies by kind, each with a name and a link where the
     * content still exists. Only what is shown is looked up: a page that reads
     * thousands of entries does not cost thousands of lookups.
     *
     * @param  list<string>  $tags
     * @return array<string, array{count: int, hidden: int, items: list<array{tag: string, label: ?string, hint: ?string, url: ?string}>}>
     */
    private function groups(array $tags): array
    {
        $groups = [];

        foreach (Inspector::group($tags) as $kind => $members) {
            $shown = array_slice($members, 0, self::LIST_LIMIT);
            $described = $this->relations->describe($shown);

            $groups[$kind] = [
                'count' => count($members),
                'hidden' => count($members) - count($shown),
                'items' => array_map(fn (string $tag): array => [
                    'tag' => $tag,
                    'label' => $described[$tag]['label'] ?? null,
                    'hint' => $described[$tag]['hint'] ?? null,
                    'url' => $described[$tag]['url'] ?? null,
                ], $shown),
            ];
        }

        return $groups;
    }
}
