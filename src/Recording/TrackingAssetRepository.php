<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Assets\AssetRepository;

/**
 * Records assets resolved by id or URL rather than by query.
 *
 * Both skip the query builder entirely — they build the asset straight off its
 * container — and both are reached from rendering: Bard resolves inline images
 * through find(), and the glide tag resolves a string `src` the same way. find()
 * and findOrFail() dispatch through these two, so hooking them covers all four.
 *
 * all(), whereContainer() and whereFolder() are left alone: they go through the
 * container's own query, which TrackingAssetQueryBuilder already records.
 *
 * Not final: a host app's tests mock the facade over this class, which Mockery
 * cannot do for a final one. See FacadeMockingTest.
 */
class TrackingAssetRepository extends AssetRepository
{
    use RecordsAssetLookups;

    public function __construct(
        private readonly DependencyRecorder $recorder,
    ) {}

    public function findById(string $id)
    {
        return $this->recordLookup(fn () => parent::findById($id));
    }

    public function findByUrl(string $url)
    {
        return $this->recordLookup(fn () => parent::findByUrl($url));
    }
}
