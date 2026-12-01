<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Support;

use RoxDigital\CacheInvalidation\Tag;
use Statamic\Facades\Site;

/**
 * Decides when list tags are narrowed to a site, and expands a tag across sites
 * when a save has to reach all of them.
 *
 * Scoping is a multisite concern only. On a single site "collection:articles"
 * and "collection:articles@default" describe the same pages, so the unscoped form
 * is kept: graphs recorded before scoping existed stay valid, and nothing changes
 * for the common case.
 */
final class Sites
{
    public static function scoping(): bool
    {
        return Site::all()->count() > 1;
    }

    /**
     * @return list<string>
     */
    public static function handles(): array
    {
        return Site::all()->keys()->map(fn ($handle): string => (string) $handle)->values()->all();
    }

    /**
     * The tag a read records: scoped when the read was limited to known sites on
     * a multisite install, the plain tag otherwise.
     *
     * @param  list<string>|null  $sites  null when the read was not limited by site
     * @return list<string>
     */
    public static function recorded(string $tag, ?array $sites): array
    {
        if ($sites === null || $sites === [] || ! self::scoping()) {
            return [$tag];
        }

        return array_map(fn (string $site): string => Tag::inSite($tag, $site), $sites);
    }

    /**
     * The tags a save of something in the given sites has to resolve: always the
     * plain tag, since unscoped reads and pre-upgrade graph rows carry it, plus the
     * scoped variant for each affected site.
     *
     * @param  list<string>|null  $sites  null for "every site"
     * @return list<string>
     */
    public static function resolved(string $tag, ?array $sites = null): array
    {
        if (! self::scoping()) {
            return [$tag];
        }

        $sites ??= self::handles();

        return [$tag, ...array_map(fn (string $site): string => Tag::inSite($tag, $site), array_values(array_unique($sites)))];
    }
}
