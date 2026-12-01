<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use RoxDigital\CacheInvalidation\Recording\AppliesInheritedScopes;
use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use RoxDigital\CacheInvalidation\Recording\RecordsAssetReads;
use Statamic\Eloquent\Assets\AssetQueryBuilder;
use Statamic\Facades\AssetContainer;

/**
 * The statamic/eloquent-driver counterpart of TrackingAssetQueryBuilder. Hooks the
 * same terminals as TrackingEloquentEntryQueryBuilder.
 */
class TrackingEloquentAssetQueryBuilder extends AssetQueryBuilder
{
    use AppliesInheritedScopes;
    use RecordsAssetReads;

    public function __construct(
        Builder $builder,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($builder);
    }

    public function get($columns = ['*'])
    {
        $this->recordAssetScope();

        return parent::get($columns);
    }

    public function paginate($perPage = null, $columns = ['*'], $pageName = 'page', $page = null)
    {
        $this->recordAssetScope();

        return parent::paginate($perPage, $columns, $pageName, $page);
    }

    public function count()
    {
        $this->recordAssetScope(itemsFollow: false);

        return parent::count();
    }

    public function exists()
    {
        $this->recordAssetScope(itemsFollow: false);

        return parent::exists();
    }

    public function getCountForPagination()
    {
        $this->recordAssetScope(itemsFollow: false);

        return parent::getCountForPagination();
    }

    /**
     * A call that hands back the builder is still composing the query; anything
     * else has read from the database, so the scope is recorded.
     */
    public function __call($method, $args)
    {
        $result = parent::__call($method, $args);

        if ($result !== $this) {
            $this->recordAssetScope(itemsFollow: false);
        }

        return $result;
    }

    protected function transform($items, $columns = [])
    {
        $assets = parent::transform($items, $columns);

        $this->recordAssetItems($assets);

        return $assets;
    }

    protected function recorder(): DependencyRecorder
    {
        return $this->recorder;
    }

    protected function assetWheres(): WhereClauses
    {
        return WhereClauses::of($this->builder->getQuery()->wheres);
    }

    /**
     * A query that is not limited to known containers spans all of them.
     */
    protected function queriedContainers(): array
    {
        return $this->assetWheres()->valuesOf('container')
            ?? AssetContainer::all()->map->handle()->filter()->values()->all();
    }
}
