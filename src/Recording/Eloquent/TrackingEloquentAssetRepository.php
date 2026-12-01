<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use RoxDigital\CacheInvalidation\Recording\RecordsAssetLookups;
use Statamic\Contracts\Assets\Asset;
use Statamic\Eloquent\Assets\AssetRepository;

/**
 * The statamic/eloquent-driver asset repository, with id and URL lookups
 * recorded; see RecordsAssetLookups.
 *
 * Not final: a host app's tests mock the facade over this class.
 */
class TrackingEloquentAssetRepository extends AssetRepository
{
    use RecordsAssetLookups;

    public function __construct(
        private readonly DependencyRecorder $recorder,
    ) {}

    public function findById($id): ?Asset
    {
        return $this->recordLookup(fn () => parent::findById($id));
    }

    public function findByUrl(string $url)
    {
        return $this->recordLookup(fn () => parent::findByUrl($url));
    }
}
