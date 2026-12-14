<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Console;

use Illuminate\Console\Command;
use RoxDigital\CacheInvalidation\CachedUrls;
use RoxDigital\CacheInvalidation\Graph\DependencyGraph;
use RoxDigital\CacheInvalidation\Graph\NullGraph;
use RoxDigital\CacheInvalidation\Support\Coverage;
use RoxDigital\CacheInvalidation\Support\Sites;
use Statamic\StaticCaching\Cacher;
use Statamic\StaticCaching\Cachers\NullCacher;
use Throwable;

/**
 * Deploy-time check. Exits non-zero when invalidation cannot work, so a broken
 * setup fails the pipeline instead of quietly serving stale pages.
 */
final class DoctorCommand extends Command
{
    protected $signature = 'cache-invalidation:doctor';

    protected $description = 'Verify that cache invalidation can actually work on this environment';

    /**
     * Rule keys from v1. Ignored now that dependencies are observed rather than
     * declared, but silently ignoring them would leave a site believing its rules
     * still mean something.
     */
    private const OBSOLETE_KEYS = [
        'pagebuilder_collections',
        'globals_flush_all',
        'navs_flush_all',
        'collection_trees_flush_all',
        'forms_flush_all',
        'global_target_blocks',
        'global_urls',
        'collection_entry_rules',
        'collection_urls',
        'taxonomy_target_blocks',
        'taxonomy_urls',
    ];

    public function handle(DependencyGraph $graph, CachedUrls $cached, Cacher $cacher, Coverage $coverage): int
    {
        $failed = false;

        $this->line('');

        if (! config('statamic.static_caching.strategy') || $cacher instanceof NullCacher) {
            $this->components->info('Static caching is disabled. Nothing to invalidate.');

            return self::SUCCESS;
        }

        $this->check('Static caching strategy', (string) config('statamic.static_caching.strategy'), true);

        $driver = (string) (config('cache_invalidation.driver') ?: 'sqlite');
        $this->check('Graph driver', $driver, true);

        if ($graph instanceof NullGraph) {
            $this->components->warn('The null driver records nothing, so every save clears the entire cache.');
        }

        try {
            $graph->stats();
            $this->check('Graph reachable', 'yes', true);
        } catch (Throwable $e) {
            $this->check('Graph reachable', $e->getMessage(), false);
            $failed = true;
        }

        if ($driver === 'sqlite') {
            $loaded = extension_loaded('pdo_sqlite');
            $this->check('pdo_sqlite', $loaded ? 'loaded' : 'missing', $loaded);
            $failed = $failed || ! $loaded;

            $path = (string) (config('cache_invalidation.sqlite_path')
                ?: storage_path('statamic/cache-invalidation.sqlite'));
            $writable = is_writable(is_file($path) ? $path : dirname($path));
            $this->check('Sqlite path writable', $path, $writable);
            $failed = $failed || ! $writable;
        }

        if ($driver === 'redis') {
            $connection = (string) (config('cache_invalidation.redis_connection') ?: 'default');
            $this->check('Redis connection', $connection, true);
        }

        if (! $failed) {
            $cachedUrls = $cached->all();
            $untracked = count(array_diff($cachedUrls, $graph->urls()));

            $this->check(
                'Cached URLs tracked',
                sprintf('%d of %d', count($cachedUrls) - $untracked, count($cachedUrls)),
                true,
            );

            if ($untracked > 0) {
                $this->components->warn(
                    $untracked.' cached URL(s) are untracked and will be cleared by any save until re-rendered. '
                    .'Expected right after a deploy or a full flush.'
                );
            }
        }

        $this->check(
            'Invalidator',
            class_basename((string) config('statamic.static_caching.invalidation.class')),
            true,
        );

        $this->reportCoverage($coverage);

        if (Sites::scoping()) {
            $this->check('Sites', count(Sites::handles()).', list tags scoped per site', true);
        }

        $this->line('');

        if (! $coverage->complete()) {
            $this->components->warn(
                'Not tracked: '.collect($coverage->gaps())->map(fn (string $class, string $type): string => "{$type} ({$class})")->implode(', ')
                .'. These are bound to a class the addon does not recognise, so their reads cannot be observed. '
                .'Every cached page is recorded as depending on everything until that changes: invalidation stays '
                .'correct, but every save clears the whole cache.'
            );
            $this->line('');
        }

        if ($obsolete = array_values(array_filter(
            self::OBSOLETE_KEYS,
            fn (string $key): bool => config()->has("cache_invalidation.{$key}"),
        ))) {
            $this->components->warn(
                'config/cache_invalidation.php still declares v1 rule keys, which are ignored. '
                . 'Safe to delete: ' . implode(', ', $obsolete)
            );
            $this->line('');
        }

        if ($failed) {
            $this->components->error('Cache invalidation cannot work on this environment.');

            return self::FAILURE;
        }

        $this->components->info('Cache invalidation is ready.');

        return self::SUCCESS;
    }

    /**
     * One line per content type, naming the driver it is observed through.
     */
    private function reportCoverage(Coverage $coverage): void
    {
        foreach ($coverage->drivers() as $type => $driver) {
            $this->check('Tracking '.$type, $driver === 'eloquent' ? 'eloquent driver' : 'flat files', true);
        }

        foreach ($coverage->gaps() as $type => $class) {
            $this->check('Tracking '.$type, 'not tracked: '.class_basename($class), false);
        }
    }

    private function check(string $label, string $value, bool $ok): void
    {
        $this->components->twoColumnDetail(
            $label,
            ($ok ? '<info>' : '<fg=red>').$value.($ok ? '</info>' : '</>'),
        );
    }
}
