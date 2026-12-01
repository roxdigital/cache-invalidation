<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation;

use RoxDigital\CacheInvalidation\Fragments\FragmentCache;
use RoxDigital\CacheInvalidation\Graph\DependencyGraph;
use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use Statamic\StaticCaching\Cacher;

/**
 * The addon's public API, for dependencies it cannot observe on its own.
 *
 * Entries, terms, globals and forms are recorded automatically — none of this is
 * needed for them. It exists for data that reaches a template from outside
 * Statamic's repositories: an HTTP call, a custom Eloquent model, a file. Nothing
 * observes those reads, and nothing knows when they change, so both halves have to
 * be declared:
 *
 *     // while rendering, or via @cachetags('api:reviews')
 *     CacheTags::add('api:reviews');
 *
 *     // in the job that refetched them
 *     CacheTags::invalidate('api:reviews');
 *
 * Tags are arbitrary strings. Namespacing them like the built-in ones
 * ("api:reviews", not "reviews") keeps them from colliding with a future built-in.
 */
final class CacheTags
{
    public function __construct(
        private readonly DependencyRecorder $recorder,
        private readonly DependencyGraph $graph,
        private readonly Cacher $cacher,
    ) {}

    /**
     * Record tags against the page currently rendering.
     */
    public function add(string ...$tags): void
    {
        $this->recorder->add(...$tags);
    }

    /**
     * Run a callback without recording anything it reads.
     *
     * For page furniture that is built out of content but is not the page's
     * content: a navigation, a footer, a "latest posts" strip in the shared
     * layout. Left alone, every entry those touch becomes a dependency of every
     * page that carries them, so renaming one menu item clears the whole site.
     *
     * Pair it with add() to leave a single honest dependency in its place:
     *
     *     CacheTags::add('nav:main');
     *
     *     $menu = CacheTags::withoutRecording(fn () => $this->buildMenu());
     *
     * Saving the navigation then clears the pages that render it, while saving
     * one page it links to does not. The trade-off is deliberate: that menu item
     * shows its old title on already-cached pages until they are cleared for some
     * other reason. Statamic's own {{ nav }} tag is handled this way internally;
     * this is for navigation a site builds itself.
     */
    public function withoutRecording(callable $callback): mixed
    {
        return $this->recorder->suppressed($callback);
    }

    /**
     * Cache::remember() for rendered output, keeping the page's dependencies.
     *
     * A fragment served from cache reads nothing, so a page built around a plain
     * Cache::remember() is recorded without whatever the fragment shows, and does
     * not clear when that changes. This stores the tags the callback recorded with
     * the value and replays them on every hit:
     *
     *     $footer = CacheTags::remember('footer', 3600, fn () => view('footer')->render());
     *
     * The cache entry belongs to this method; read it back through it. Statamic's
     * {{ cache }} tag and Blade's @cache from ryangjchandler/blade-cache-directive
     * are covered automatically.
     *
     * @param  \DateTimeInterface|\DateInterval|int|null  $ttl  null caches forever
     */
    public function remember(string $key, \DateTimeInterface|\DateInterval|int|null $ttl, \Closure $callback): mixed
    {
        return app(FragmentCache::class)->remember($key, $ttl, $callback);
    }

    /**
     * Clear every cached URL carrying any of the given tags.
     *
     * Returns the number of URLs cleared.
     */
    public function invalidate(string ...$tags): int
    {
        $urls = $this->urlsFor(...$tags);

        if ($urls === []) {
            return 0;
        }

        config('statamic.static_caching.background_recache', false)
            ? $this->cacher->refreshUrls($urls)
            : $this->cacher->invalidateUrls($urls);

        return count($urls);
    }

    /**
     * The cached URLs carrying any of the given tags, without clearing them.
     *
     * @return list<string>
     */
    public function urlsFor(string ...$tags): array
    {
        $tags = array_values(array_filter($tags, static fn (string $tag): bool => $tag !== ''));

        if ($tags === []) {
            return [];
        }

        // Unlike a content save, this deliberately does not sweep up cached URLs
        // that are absent from the graph. That safety net exists so routine
        // editing can never leave a page stale, and the next content save applies
        // it anyway; folding it in here would make an explicit, targeted call
        // clear the entire cache right after a deploy.
        return $this->graph->urlsFor([...$tags, Tag::OVERFLOW]);
    }
}
