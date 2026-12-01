<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Invalidation;

use Statamic\StaticCaching\Invalidate;

/**
 * Statamic's invalidation subscriber, passing a saved navigation tree on as the
 * tree rather than the navigation it belongs to.
 *
 * A tree is one site's menu. Handed the whole Nav, the invalidator can only clear
 * the menu everywhere, so editing the English menu cleared every Dutch page that
 * renders the same navigation. With the tree, it clears the site that changed.
 *
 * Bound over the parent class: the subscriber registers its listeners as
 * `Statamic\StaticCaching\Invalidate@method`, and the queued job resolves that
 * class through the container, so the binding reaches it without touching the
 * event registration.
 */
class SiteAwareInvalidate extends Invalidate
{
    public function refreshNavByTree($event)
    {
        $this->invalidator->refresh($event->tree);
    }
}
