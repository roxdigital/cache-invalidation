<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;

/**
 * The asset counterpart of RecordsEntryReads, shared by the Stache and Eloquent
 * asset builders.
 *
 * An asset is identified by its path within the container, which is the column
 * the assets fieldtype queries: `$container->queryAssets()->whereIn('path', ...)`
 * is an item lookup and records only the assets it returns.
 */
trait RecordsAssetReads
{
    abstract protected function recorder(): DependencyRecorder;

    abstract protected function assetWheres(): WhereClauses;

    /**
     * @return list<string> the containers queried; [] when none could be determined
     */
    abstract protected function queriedContainers(): array;

    /**
     * @param  bool  $itemsFollow  false for terminals that read without hydrating
     *                             assets; a pinned query then records the assets it
     *                             asked for. See RecordsEntryReads.
     */
    protected function recordAssetScope(bool $itemsFollow = true): void
    {
        $wheres = $this->assetWheres();

        if ($wheres->boundedBy(['id', 'path'])) {
            if ($itemsFollow) {
                return;
            }

            if (($ids = $this->boundedAssetIds($wheres)) !== null) {
                $this->recorder()->assets($ids);

                return;
            }
        }

        foreach ($this->queriedContainers() as $handle) {
            $this->recorder()->assetContainer($handle);
        }
    }

    /**
     * Asset ids, "{container}::{path}", from an id or a path clause; null when a
     * path clause cannot be tied to exactly one container.
     *
     * @return list<string>|null
     */
    private function boundedAssetIds(WhereClauses $wheres): ?array
    {
        if ($wheres->boundedBy(['id']) && ($ids = $wheres->valuesOf('id')) !== null) {
            return $ids;
        }

        $paths = $wheres->valuesOf('path');
        $containers = $this->queriedContainers();

        if ($paths === null || count($containers) !== 1) {
            return null;
        }

        return array_map(fn (string $path): string => $containers[0].'::'.$path, $paths);
    }

    /**
     * @param  iterable<mixed>  $assets
     */
    protected function recordAssetItems(iterable $assets): void
    {
        $ids = [];

        foreach ($assets as $asset) {
            if (is_object($asset) && method_exists($asset, 'id')) {
                $ids[] = $asset->id();
            }
        }

        $this->recorder()->assets($ids);
    }
}
