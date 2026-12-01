<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Tags\Structure;

/**
 * `{{ structure }}`, recorded as the structure rather than its pages; see
 * RecordsStructureTags.
 */
final class TrackingStructureTag extends Structure
{
    use RecordsStructureTags;
}
