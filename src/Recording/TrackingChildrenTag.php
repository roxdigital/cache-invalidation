<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Tags\Children;

/**
 * `{{ children }}`, recorded as the collection whose tree it lists; see
 * RecordsStructureTags.
 *
 * Children extends Tags\Structure, not Tags\Nav, so replacing the nav tag never
 * reached it. Its only recorded read used to be Statamic's tree validation, and
 * once that stopped counting as rendered output a children listing recorded
 * nothing that a child's save resolved.
 */
final class TrackingChildrenTag extends Children
{
    use RecordsStructureTags;
}
