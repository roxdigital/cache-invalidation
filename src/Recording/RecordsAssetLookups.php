<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

/**
 * An asset lookup by id or URL is an item lookup however the driver performs it.
 *
 * The Eloquent driver resolves an id with a query on container, folder and
 * basename, which reads like a list query and would record the whole container.
 * Suppressing the lookup and recording the asset it returned keeps the one
 * dependency that is real, on both drivers alike.
 */
trait RecordsAssetLookups
{
    private function recordLookup(callable $lookup): mixed
    {
        $asset = $this->recorder->suppressed($lookup);

        if (is_object($asset) && method_exists($asset, 'id')) {
            $this->recorder->assets([$asset->id()]);
        }

        return $asset;
    }
}
