<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use Statamic\Assets\QueryBuilder;
use Statamic\Contracts\Assets\AssetContainer;
use Statamic\Facades\AssetContainer as AssetContainers;
use Statamic\Stache\Stores\Store;

/**
 * The asset equivalent of TrackingEntryQueryBuilder, for the Stache driver. Same
 * two hooks, same reasons; what is recorded is decided in RecordsAssetReads.
 *
 * Building an asset is cheap and does not read its meta, so nothing here adds
 * work to the render beyond the tag itself.
 */
final class TrackingAssetQueryBuilder extends QueryBuilder
{
    use AppliesInheritedScopes;
    use RecordsAssetReads;

    public function __construct(
        Store $store,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($store);
    }

    public function getFilteredKeys()
    {
        $this->recordAssetScope();

        return parent::getFilteredKeys();
    }

    public function pluck($column, $key = null)
    {
        $this->recordAssetScope(itemsFollow: false);

        return parent::pluck($column, $key);
    }

    public function count()
    {
        $this->recordAssetScope(itemsFollow: false);

        return parent::count();
    }

    protected function getItems($keys)
    {
        $items = parent::getItems($keys);

        $this->recordAssetItems($items);

        return $items;
    }

    protected function recorder(): DependencyRecorder
    {
        return $this->recorder;
    }

    protected function assetWheres(): WhereClauses
    {
        return WhereClauses::of($this->wheres);
    }

    /**
     * where('container', ...) never lands in $wheres — the parent intercepts it.
     * A query without one throws in the parent, so there is nothing to record.
     */
    protected function queriedContainers(): array
    {
        $container = $this->container;

        if ($container instanceof AssetContainer) {
            return [(string) $container->handle()];
        }

        return is_string($container) && $container !== '' ? [$container] : [];
    }
}
