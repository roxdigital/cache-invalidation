<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Fragments;

use Illuminate\Support\Facades\Cache;
use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;

/**
 * A dependency-keeping @cache / @endcache for sites using
 * ryangjchandler/blade-cache-directive; see FragmentCache.
 *
 * That package compiles @cache to inline PHP around Cache::has(), get() and put(),
 * with no hook to observe a hit. The directives are re-registered here with the
 * package's exact semantics — same arguments, same config keys, same cache
 * entries — plus a capture on a miss and a replay on a hit. The tags are stored
 * before the fragment, so a concurrent hit never finds one without the other; a
 * hit that still does (a fragment from before install) replays "depends on
 * everything". Registered only when
 * the package is installed, and after it, so these are the ones Blade compiles.
 */
final class BladeCacheDirective
{
    /** @var list<int> */
    private static array $open = [];

    public static function compileStart(string $expression): string
    {
        return "<?php
            \$__cache_directive_arguments = [{$expression}];

            if (count(\$__cache_directive_arguments) === 2) {
                [\$__cache_directive_key, \$__cache_directive_ttl] = \$__cache_directive_arguments;
            } else {
                [\$__cache_directive_key] = \$__cache_directive_arguments;
                \$__cache_directive_ttl = config('blade-cache-directive.ttl');
            }

            if (config('blade-cache-directive.enabled') && \\Illuminate\\Support\\Facades\\Cache::has(\$__cache_directive_key)) {
                \\".self::class."::hit(\$__cache_directive_key);
                echo \\Illuminate\\Support\\Facades\\Cache::get(\$__cache_directive_key);
            } else {
                \\".self::class."::miss();
                \$__cache_directive_buffering = true;

                ob_start();
        ?>";
    }

    public static function compileEnd(): string
    {
        return "<?php
                \$__cache_directive_buffer = ob_get_clean();

                \\".self::class."::stored(\$__cache_directive_key, \$__cache_directive_ttl);
                \\Illuminate\\Support\\Facades\\Cache::put(\$__cache_directive_key, \$__cache_directive_buffer, \$__cache_directive_ttl);

                echo \$__cache_directive_buffer;

                unset(\$__cache_directive_key, \$__cache_directive_ttl, \$__cache_directive_buffer, \$__cache_directive_buffering, \$__cache_directive_arguments);
            }
        ?>";
    }

    public static function hit(string $key): void
    {
        app(FragmentCache::class)->replayTags(Cache::store(), $key);
    }

    public static function miss(): void
    {
        self::$open[] = app(DependencyRecorder::class)->openCapture();
    }

    public static function stored(string $key, mixed $ttl): void
    {
        $capture = array_pop(self::$open);

        if ($capture === null) {
            return;
        }

        $tags = app(DependencyRecorder::class)->closeCapture($capture);

        app(FragmentCache::class)->storeTags(Cache::store(), $key, $tags, is_int($ttl) || $ttl instanceof \DateTimeInterface || $ttl instanceof \DateInterval ? $ttl : null);
    }

    /**
     * Between requests in a long-running process.
     */
    public static function reset(): void
    {
        self::$open = [];
    }
}
