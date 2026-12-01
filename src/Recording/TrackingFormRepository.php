<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Forms\FormRepository;

/**
 * The file-backed form repository, with lookups recorded; see TracksFormLookups.
 *
 * Not final: a host app's tests mock the facade over this class, which Mockery
 * cannot do for a final one. See FacadeMockingTest.
 */
class TrackingFormRepository extends FormRepository
{
    use TracksFormLookups;
}
