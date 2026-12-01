<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Stache\Repositories\NavigationRepository;

/**
 * The Stache navigation repository, with lookups recorded; see TracksNavigationLookups.
 *
 * Not final: a host app's tests mock the facade over this class, which Mockery
 * cannot do for a final one. See FacadeMockingTest.
 */
class TrackingNavigationRepository extends NavigationRepository
{
    use TracksNavigationLookups;
}
