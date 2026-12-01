<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Support\Sites;
use RoxDigital\CacheInvalidation\Tag;
use Statamic\Contracts\Structures\Tree;
use Statamic\Stache\Stache;

/**
 * A second, independent recording point for navigations, for both drivers.
 *
 * Rendering a nav always needs its tree, so this catches a template that already
 * holds a Nav object and never goes back through the repository. Belt and braces
 * on purpose: an unrecorded nav means a stale menu, which is the one failure a
 * visitor notices immediately. A tree belongs to one site, so on a multisite
 * install the tag is scoped to it.
 */
trait TracksNavTreeLookups
{
    public function __construct(
        Stache $stache,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($stache);
    }

    public function find(string $handle, string $site): ?Tree
    {
        $tree = parent::find($handle, $site);

        if ($tree !== null) {
            $this->recorder->add(...Sites::recorded(Tag::nav($handle), [$site]));
        }

        return $tree;
    }
}
