<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Concerns;

use Statamic\StaticCaching\Cacher;

/**
 * Seeds pages into the static cache with a known tag set, so a test states a
 * page's dependencies in one line and then asserts what a real save cleared.
 */
trait SeedsStaticCache
{
    /**
     * @param  list<string>  $tags
     */
    protected function cache(string $path, array $tags): void
    {
        $cacher = app(Cacher::class);
        $domain = $cacher->getBaseUrl();

        $cacher->cacheUrl(md5($path), $path, $domain);

        if ($tags !== []) {
            $this->graph->record($domain.$path, $tags);
        }
    }

    /**
     * @param  list<string>  $expected
     */
    protected function assertCachedIs(array $expected): void
    {
        $cacher = app(Cacher::class);

        $this->assertEqualsCanonicalizing(
            $expected,
            $cacher->getUrls($cacher->getBaseUrl())->values()->all(),
        );
    }
}
