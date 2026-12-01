<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use RoxDigital\CacheInvalidation\Recording\TracksFormLookups;
use Statamic\Eloquent\Forms\FormRepository;

/**
 * The statamic/eloquent-driver form repository, with lookups recorded; see
 * TracksFormLookups.
 *
 * Not final: a host app's tests mock the facade over this class.
 */
class TrackingEloquentFormRepository extends FormRepository
{
    use TracksFormLookups;
}
