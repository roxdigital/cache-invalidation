<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Fragments;

use Illuminate\Support\Facades\Cache as LaraCache;
use ReflectionMethod;
use Statamic\Tags\Cache;
use Statamic\View\Antlers\Language\Runtime\LiteralReplacementManager;
use Statamic\View\Antlers\Language\Runtime\StackReplacementManager;
use Throwable;

/**
 * Statamic's {{ cache }} tag, with the fragment's dependencies kept; see
 * FragmentCache.
 *
 * The parent's get-or-render is reproduced here rather than wrapped. Wrapping
 * meant deciding hit or miss with one read and letting the parent decide again
 * with a second; between the two, a concurrent render could store the fragment,
 * the parent would serve it without rendering, and the empty capture would be
 * written over the real tags — leaving every later hit recording nothing. One
 * read decides here, and the tags are stored before the fragment, so a hit can
 * never find a fragment without them.
 *
 * Key, lifetime and the enabled check come from the parent's private helpers,
 * read through reflection so the two can never disagree; selftest checks they
 * and the replacement managers still exist. Tags are bound through the
 * container (Tags\Loader::init), the same seam the nav tag uses.
 */
class TrackingCacheTag extends Cache
{
    public function index()
    {
        try {
            $enabled = (bool) $this->callParent('isEnabled');
            $key = (string) $this->callParent('getCacheKey');
            $ttl = $this->callParent('getCacheLength');
        } catch (Throwable) {
            // A Statamic release that reshaped the tag: render as Statamic would,
            // and let the page carry whatever that render recorded.
            return parent::index();
        }

        if (! $enabled) {
            return parent::index();
        }

        $fragments = app(FragmentCache::class);
        $store = $this->store();
        $nestedCallsKey = $key.'_sections_stacks';

        if ($cached = $store->get($key)) {
            $fragments->replayTags($store, $key);

            $nestedResults = $store->get($nestedCallsKey);

            if ($nestedResults != null) {
                StackReplacementManager::restoreCachedStacks($nestedResults['stacks']);
                LiteralReplacementManager::restoreCachedSections($nestedResults['sections']);
            }

            return $cached;
        }

        [$html, $tags] = $fragments->capture(fn (): string => (string) $this->parse([]));

        $fragments->storeTags($store, $key, $tags, $ttl);
        $store->put($key, $html, $ttl);

        $cachedSections = LiteralReplacementManager::getCachedSections();
        $cachedStacks = StackReplacementManager::getCachedStacks();

        if (! empty($cachedSections) || ! empty($cachedStacks)) {
            $store->put($nestedCallsKey, [
                'sections' => $cachedSections,
                'stacks' => $cachedStacks,
            ], $ttl);
        }

        StackReplacementManager::clearCachedStacks();
        LiteralReplacementManager::clearCachedSections();

        return $html;
    }

    /**
     * The same store the parent reads, tags included, so flushing a cache tag
     * flushes the stored dependencies with the fragment.
     */
    private function store(): \Illuminate\Contracts\Cache\Repository
    {
        $store = LaraCache::store($this->params->get('store'));

        if (count($tags = $this->params->explode('tags', []))) {
            $store = $store->tags($tags);
        }

        return $store;
    }

    private function callParent(string $method): mixed
    {
        $reflection = new ReflectionMethod(Cache::class, $method);

        return $reflection->invoke($this);
    }
}
