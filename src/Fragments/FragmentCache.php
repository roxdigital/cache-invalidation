<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Fragments;

use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use RoxDigital\CacheInvalidation\Tag;

/**
 * Keeps a fragment cache from hiding a page's dependencies.
 *
 * A fragment served from cache reads nothing, so the page it lands on would be
 * recorded without the navigation, globals or entries inside it, and would not
 * clear when they change. The tags a fragment's render recorded are stored with
 * it and replayed on every hit.
 *
 * Two storage shapes:
 *
 * - remember() owns its cache entry and stores value and tags together, so they
 *   cannot be evicted separately.
 * - Fragments cached by someone else's code (Statamic's {{ cache }} tag, a Blade
 *   @cache directive) keep their own entry untouched; the tags go in a sibling
 *   key with the same lifetime. A hit whose sibling is missing — a fragment
 *   cached before this addon was installed, or an evicted sibling — replays the
 *   overflow tag, so the page clears on any save until it is rendered again.
 */
final class FragmentCache
{
    public const SIBLING_SUFFIX = ':cache-invalidation-tags';

    private const VALUE = '__cache_invalidation_value';

    private const TAGS = '__cache_invalidation_tags';

    public function __construct(
        private readonly DependencyRecorder $recorder,
    ) {}

    /**
     * Cache::remember(), with the callback's dependencies replayed on every hit.
     *
     * @param  DateTimeInterface|DateInterval|int|null  $ttl  null caches forever
     */
    public function remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback, ?Repository $store = null): mixed
    {
        $store ??= Cache::store();

        $cached = $store->get($key);

        if (is_array($cached) && array_key_exists(self::VALUE, $cached) && is_array($cached[self::TAGS] ?? null)) {
            $this->recorder->add(...$cached[self::TAGS]);

            return $cached[self::VALUE];
        }

        [$value, $tags] = $this->recorder->capture($callback);

        $this->put($store, $key, [self::VALUE => $value, self::TAGS => $tags], $ttl);

        return $value;
    }

    /**
     * Run a fragment render that someone else caches, capturing its tags.
     *
     * @return array{0: mixed, 1: list<string>}
     */
    public function capture(callable $render): array
    {
        return $this->recorder->capture($render);
    }

    /**
     * Store a foreign fragment's tags next to it.
     *
     * @param  list<string>  $tags
     */
    public function storeTags(Repository $store, string $key, array $tags, DateTimeInterface|DateInterval|int|null $ttl): void
    {
        $this->put($store, $key.self::SIBLING_SUFFIX, array_values($tags), $ttl);
    }

    /**
     * Replay a foreign fragment's tags on a hit.
     */
    public function replayTags(Repository $store, string $key): void
    {
        $tags = $store->get($key.self::SIBLING_SUFFIX);

        is_array($tags)
            ? $this->recorder->add(...array_filter($tags, 'is_string'))
            : $this->recorder->add(Tag::OVERFLOW);
    }

    private function put(Repository $store, string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl): void
    {
        $ttl === null
            ? $store->forever($key, $value)
            : $store->put($key, $value, $ttl);
    }
}
