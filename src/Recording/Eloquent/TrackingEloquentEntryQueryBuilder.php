<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use RoxDigital\CacheInvalidation\Recording\AppliesInheritedScopes;
use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use RoxDigital\CacheInvalidation\Recording\RecordsEntryReads;
use Statamic\Eloquent\Entries\EntryQueryBuilder;

/**
 * The statamic/eloquent-driver counterpart of TrackingEntryQueryBuilder.
 *
 * An Eloquent builder has no single funnel like the Stache's getFilteredKeys(),
 * so the scope is recorded at every terminal method that reaches the database:
 * get() (which first(), chunk(), lazy() and sole() go through), pluck() —
 * which the driver answers from the database directly for entry columns —
 * paginate(), count(), exists(), getCountForPagination(), and anything that
 * falls through __call() to the Eloquent builder and returns a result.
 * Recording is idempotent, so a terminal that calls another costs nothing extra.
 *
 * Items are recorded in transform(), which every hydrating path shares, plus the
 * one path that skips it: find().
 */
class TrackingEloquentEntryQueryBuilder extends EntryQueryBuilder
{
    use AppliesInheritedScopes;
    use RecordsEntryReads;

    public function __construct(
        Builder $builder,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($builder);
    }

    public function get($columns = ['*'])
    {
        $this->recordEntryScope();

        return parent::get($columns);
    }

    public function paginate($perPage = null, $columns = ['*'], $pageName = 'page', $page = null)
    {
        $this->recordEntryScope();

        return parent::paginate($perPage, $columns, $pageName, $page);
    }

    public function count()
    {
        $this->recordEntryScope(itemsFollow: false);

        return parent::count();
    }

    public function exists()
    {
        $this->recordEntryScope(itemsFollow: false);

        return parent::exists();
    }

    public function getCountForPagination()
    {
        $this->recordEntryScope(itemsFollow: false);

        return parent::getCountForPagination();
    }

    public function find($id, $columns = ['*'])
    {
        $entry = parent::find($id, $columns);

        if ($entry !== null) {
            $this->recordEntryItems([$entry]);
        }

        return $entry;
    }

    /**
     * The driver plucks entry columns (id, slug, uri, mapped fields…) straight
     * from the database, bypassing get() and transform().
     */
    public function pluck($column, $key = null)
    {
        $this->recordEntryScope(itemsFollow: false);

        return parent::pluck($column, $key);
    }

    /**
     * Everything the parent does not define falls through to the Eloquent
     * builder. A call that hands back the builder is still composing the query;
     * anything else — doesntExist(), value(), sum(), cursor() — has read from the
     * database without hydrating entries, so the query's scope is recorded.
     */
    public function __call($method, $args)
    {
        $result = parent::__call($method, $args);

        if ($result !== $this) {
            $this->recordEntryScope(itemsFollow: false);
        }

        return $result;
    }

    protected function transform($items, $columns = [])
    {
        $entries = parent::transform($items, $columns);

        $this->recordEntryItems($entries);

        return $entries;
    }

    protected function recorder(): DependencyRecorder
    {
        return $this->recorder;
    }

    protected function entryWheres(): WhereClauses
    {
        return WhereClauses::of($this->builder->getQuery()->wheres, ['origin_id' => 'origin']);
    }

    protected function queriedCollections(): array
    {
        return $this->entryWheres()->valuesOf('collection') ?? [];
    }
}
