<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use RoxDigital\CacheInvalidation\Recording\TracksNavigationLookups;
use Statamic\Eloquent\Structures\NavigationRepository;

/**
 * The statamic/eloquent-driver navigation repository, with lookups recorded; see
 * TracksNavigationLookups. The driver memoises these in Blink, so recording at the
 * repository rather than the query keeps a repeated lookup recorded.
 *
 * Not final: a host app's tests mock the facade over this class.
 */
class TrackingEloquentNavigationRepository extends NavigationRepository
{
    use TracksNavigationLookups;
}
