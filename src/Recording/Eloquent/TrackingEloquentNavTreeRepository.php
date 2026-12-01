<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use RoxDigital\CacheInvalidation\Recording\TracksNavTreeLookups;
use Statamic\Eloquent\Structures\NavTreeRepository;

/**
 * The statamic/eloquent-driver nav tree repository, with lookups recorded; see
 * TracksNavTreeLookups. The driver memoises these in Blink, so recording at the
 * repository rather than the query keeps a repeated lookup recorded.
 *
 * Not final: a host app's tests mock the facade over this class.
 */
class TrackingEloquentNavTreeRepository extends NavTreeRepository
{
    use TracksNavTreeLookups;
}
