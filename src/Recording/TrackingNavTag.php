<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Tags\Nav;

/**
 * `{{ nav }}`, recorded as the navigation rather than its pages; see
 * RecordsStructureTags.
 *
 * Statamic resolves tag classes through the container (Tags\Loader::init), so
 * binding this over Tags\Nav is enough to reach both `{{ nav:handle }}` and
 * `{{ nav for="handle" }}`.
 */
final class TrackingNavTag extends Nav
{
    use RecordsStructureTags;
}
