<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\StaticCaching\Cacher;

/**
 * RendersAndRecordsTest on statamic/eloquent-driver: a real request through the
 * frontend and the cache middleware, with every repository in the database.
 */
final class RendersThroughEloquentTest extends EloquentTestCase
{
    private string $listed;

    protected function setUp(): void
    {
        parent::setUp();

        Collection::make('articles')->save();

        $this->listed = tap(Entry::make()->collection('articles')->slug('listed')->data(['title' => 'Listed article']))->save()->id();

        $set = tap(GlobalSet::make('footer'))->save();
        $set->makeLocalization('default')->data(['phone' => '0123'])->save();

        $pages = tap(Collection::make('pages')->routes('/{slug}')->template('entry')->structureContents(['root' => false]))->save();

        $about = tap(Entry::make()->collection('pages')->slug('about')->data(['title' => 'About us']))->save();

        $pages->structure()->in('default')->tree([['entry' => $about->id()]])->save();
    }

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('view.paths', [dirname(__DIR__).'/__fixtures__/views']);
    }

    #[Test]
    public function a_rendered_page_records_what_it_read_and_clears_when_that_is_saved(): void
    {
        $this->get('/about')->assertOk()->assertSee('Listed article')->assertSee('0123');

        $cacher = app(Cacher::class);
        $tags = $this->graph->tagsFor($cacher->getBaseUrl().'/about');

        $this->assertContains('collection:articles', $tags);
        $this->assertContains("entry:{$this->listed}", $tags);
        $this->assertContains('global:footer', $tags);
        $this->assertNotContains('collection:pages', $tags, 'resolving the URL is not rendered output');
        $this->assertNotContains('*', $tags, 'every repository is tracked, so nothing falls back to depending on everything');

        Entry::find($this->listed)->data(['title' => 'Renamed'])->save();

        $this->assertSame([], $cacher->getUrls()->values()->all());
    }
}
