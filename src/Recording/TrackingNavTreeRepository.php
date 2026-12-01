<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Stache\Repositories\NavTreeRepository;

/**
 * The Stache nav tree repository, with lookups recorded; see TracksNavTreeLookups.
 *
 * Not final: a host app's tests mock the facade over this class, which Mockery
 * cannot do for a final one. See FacadeMockingTest.
 */
class TrackingNavTreeRepository extends NavTreeRepository
{
    use TracksNavTreeLookups;
}
