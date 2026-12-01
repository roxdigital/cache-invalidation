<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use Statamic\Contracts\Taxonomies\Term;
use Statamic\Eloquent\Taxonomies\TermRepository;
use Statamic\Stache\Stache;

/**
 * The statamic/eloquent-driver term repository. Its query() resolves the
 * driver's builder class from the container, which the service provider points
 * at TrackingEloquentTermQueryBuilder; find() is recorded here as well because
 * the driver memoises it in Blink.
 *
 * Not final: a host app's tests mock the facade over this class.
 */
class TrackingEloquentTermRepository extends TermRepository
{
    public function __construct(
        Stache $stache,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($stache);
    }

    public function find($id): ?Term
    {
        $term = parent::find($id);

        if ($term !== null) {
            $this->recorder->terms([$term->id()]);
        }

        return $term;
    }
}
