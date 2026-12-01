<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Support\Sites;
use RoxDigital\CacheInvalidation\Tag;
use Statamic\Contracts\Structures\Structure as StructureContract;
use Statamic\Facades\Site;
use Statamic\Support\Str;

/**
 * Represents a rendered structure — `{{ nav }}`, `{{ structure }}`,
 * `{{ children }}` — by the structure itself, not by the entries it links to.
 *
 * Statamic's TreeBuilder resolves every linked entry to build the tree, so
 * without this a nav in the shared layout put an `entry:` tag for each of its
 * items on every page. Renaming any page in the menu then cleared the entire site.
 *
 * In its place:
 *
 * - A navigation is recorded as `nav:{handle}`, which saving the navigation or
 *   its tree resolves. The consequence is deliberate: rename a page and its menu
 *   entry stays stale on already-cached pages until the navigation is saved.
 * - A collection structure is recorded as that collection's list tag, which every
 *   save in the collection and every tree save resolves. A `{{ children }}` list
 *   therefore clears when a child is renamed, added, removed or reordered.
 *
 * Either way the tree rendered is one site's, so on a multisite install the tag
 * is scoped to it. All three tags funnel through Tags\Structure::structure().
 */
trait RecordsStructureTags
{
    protected function structure($handle)
    {
        $recorder = app(DependencyRecorder::class);

        $resolved = $handle instanceof StructureContract ? $handle->handle() : $handle;

        $value = $recorder->suppressed(fn () => parent::structure($handle));

        if (is_string($resolved) && $resolved !== '' && $resolved !== 'collection::') {
            $sites = [(string) $this->params->get('site', Site::current()->handle())];

            $tag = Str::startsWith($resolved, 'collection::')
                ? Tag::collection(Str::after($resolved, 'collection::'))
                : Tag::nav($resolved);

            $recorder->add(...Sites::recorded($tag, $sites));
        }

        return $value;
    }
}
