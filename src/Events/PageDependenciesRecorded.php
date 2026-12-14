<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched once a page's dependencies are written to the graph, at the moment
 * the page enters the static cache.
 *
 * For anything that wants to know what a page was built from: a warmer, a CDN
 * purge bookkeeper, a dashboard. It fires on the render that produced the cache
 * entry, never on a cached hit, so it costs nothing on the hot path.
 */
final class PageDependenciesRecorded
{
    use Dispatchable;

    /**
     * @param  string  $url  Absolute URL, as the static cache keys it.
     * @param  list<string>  $tags  Everything the render read, including the
     *                              overflow tag when the page depends on everything.
     */
    public function __construct(
        public readonly string $url,
        public readonly array $tags,
    ) {}
}
