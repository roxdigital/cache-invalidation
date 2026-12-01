<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Stache\Repositories\EntryRepository;

/**
 * The Stache entry repository, with lookups recorded; see TracksEntryLookups.
 *
 * Not final: a host app's tests mock the facade over this class, which Mockery
 * cannot do for a final one. See FacadeMockingTest.
 */
class TrackingEntryRepository extends EntryRepository
{
    use TracksEntryLookups;
}
