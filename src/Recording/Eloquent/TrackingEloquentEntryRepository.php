<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use RoxDigital\CacheInvalidation\Recording\TracksEntryLookups;
use Statamic\Eloquent\Entries\EntryRepository;

/**
 * The statamic/eloquent-driver entry repository, with lookups recorded; see
 * TracksEntryLookups.
 *
 * Not final, for the same facade-mocking reason as TrackingEntryRepository.
 */
class TrackingEloquentEntryRepository extends EntryRepository
{
    use TracksEntryLookups;
}
