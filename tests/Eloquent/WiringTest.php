<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Recording\Eloquent;
use RoxDigital\CacheInvalidation\Support\Coverage;
use Statamic\Facades;

/**
 * The addon used to bind its Stache-based repositories over whatever was there,
 * which on an Eloquent site pointed every read at a store the driver had switched
 * off. These pin that each repository is now the tracking subclass of the
 * driver's own.
 */
final class WiringTest extends EloquentTestCase
{
    #[Test]
    public function every_repository_is_the_tracking_subclass_of_the_eloquent_one(): void
    {
        $this->assertInstanceOf(Eloquent\TrackingEloquentEntryRepository::class, Facades\Entry::getFacadeRoot());
        $this->assertInstanceOf(Eloquent\TrackingEloquentTermRepository::class, Facades\Term::getFacadeRoot());
        $this->assertInstanceOf(Eloquent\TrackingEloquentNavigationRepository::class, Facades\Nav::getFacadeRoot());
        $this->assertInstanceOf(Eloquent\TrackingEloquentFormRepository::class, Facades\Form::getFacadeRoot());
        $this->assertInstanceOf(Eloquent\TrackingEloquentAssetRepository::class, Facades\Asset::getFacadeRoot());
    }

    #[Test]
    public function queries_go_through_the_tracking_eloquent_builders(): void
    {
        $this->assertInstanceOf(Eloquent\TrackingEloquentEntryQueryBuilder::class, Facades\Entry::query());
        $this->assertInstanceOf(Eloquent\TrackingEloquentTermQueryBuilder::class, Facades\Term::query());
        $this->assertInstanceOf(Eloquent\TrackingEloquentAssetQueryBuilder::class, Facades\Asset::query());
    }

    #[Test]
    public function coverage_reports_every_type_as_tracked_through_eloquent(): void
    {
        $coverage = app(Coverage::class);

        $this->assertTrue($coverage->complete(), json_encode($coverage->gaps()));
        $this->assertSame('eloquent', $coverage->drivers()['entries']);
        $this->assertSame('eloquent', $coverage->drivers()['globals']);
    }
}
