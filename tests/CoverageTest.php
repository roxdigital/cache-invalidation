<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Support\Coverage;
use Statamic\Contracts\Entries\EntryRepository as EntryRepositoryContract;
use Statamic\Facades\Entry;
use Statamic\Stache\Repositories\EntryRepository;
use Statamic\Statamic;
use Statamic\StaticCaching\Cacher;

/**
 * A repository the addon does not recognise cannot be substituted, so its reads
 * go unrecorded. It must be left in place and the gap made safe — never replaced
 * with something the site did not ask for, and never ignored.
 */
final class CoverageTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [...parent::getPackageProviders($app), HostRepositoryProvider::class];
    }

    #[Test]
    public function an_unrecognised_repository_is_left_in_place_and_reported(): void
    {
        $this->assertInstanceOf(HostEntryRepository::class, Entry::getFacadeRoot());
        $this->assertSame(['entries' => HostEntryRepository::class], app(Coverage::class)->gaps());
    }

    #[Test]
    public function pages_then_depend_on_everything(): void
    {
        $cacher = app(Cacher::class);

        $cacher->cachePage(Request::create('http://localhost/page'), 'content');

        $this->assertContains('*', $this->graph->tagsFor('http://localhost/page'));
    }
}

class HostEntryRepository extends EntryRepository {}

class HostRepositoryProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->booting(fn () => Statamic::repository(EntryRepositoryContract::class, HostEntryRepository::class));
    }
}
