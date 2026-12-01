<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Fragments;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Facades\CacheTags;
use RoxDigital\CacheInvalidation\Fragments\FragmentCache;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use RyanChandler\BladeCacheDirective\BladeCacheDirectiveServiceProvider;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

/**
 * A fragment served from cache reads nothing. Without the stored tags, the page
 * around it would be recorded without the fragment's dependencies, and would not
 * clear when they changed. Each test renders a fragment twice — once to fill the
 * cache, once to hit it — and asserts the hit records what the miss read.
 */
final class KeepsFragmentDependenciesTest extends TestCase
{
    private string $entry;

    protected function getPackageProviders($app)
    {
        return [...parent::getPackageProviders($app), BladeCacheDirectiveServiceProvider::class];
    }

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('view.paths', [dirname(__DIR__).'/__fixtures__/views']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Collection::make('articles')->save();
        $this->entry = tap(Entry::make()->collection('articles')->slug('one')->data(['title' => 'One']))->save()->id();
    }

    #[Test]
    public function remember_replays_the_tags_its_callback_recorded(): void
    {
        $render = fn () => CacheTags::remember('teaser', 3600, fn () => Entry::find($this->entry)->get('title'));

        $miss = $this->tagsRecordedDuring($render);
        $hit = $this->tagsRecordedDuring($render);

        $this->assertSame(["entry:{$this->entry}"], $miss);
        $this->assertSame($miss, $hit);
        $this->assertSame('One', $render());
    }

    #[Test]
    public function remember_keeps_tags_of_a_fragment_first_rendered_without_recording(): void
    {
        // A fragment first built inside withoutRecording() still knows what it
        // depends on; a later hit outside it records that.
        CacheTags::withoutRecording(fn () => CacheTags::remember('teaser', 3600, fn () => Entry::find($this->entry)));

        $hit = $this->tagsRecordedDuring(fn () => CacheTags::remember('teaser', 3600, fn () => null));

        $this->assertSame(["entry:{$this->entry}"], $hit);
    }

    #[Test]
    public function suppression_inside_a_fragment_stays_suppressed_on_a_hit(): void
    {
        $render = fn () => CacheTags::remember('menu', 3600, function () {
            CacheTags::add('nav:main');

            return CacheTags::withoutRecording(fn () => Entry::find($this->entry));
        });

        $render();

        $this->assertSame(['nav:main'], $this->tagsRecordedDuring($render));
    }

    #[Test]
    public function the_antlers_cache_tag_replays_its_dependencies(): void
    {
        $miss = $this->tagsRecordedDuring(fn () => $this->assertStringContainsString('[One]', view('fragments.list')->render()));
        $hit = $this->tagsRecordedDuring(fn () => $this->assertStringContainsString('[One]', view('fragments.list')->render()));

        $this->assertContains('collection:articles', $miss);
        $this->assertContains("entry:{$this->entry}", $miss);
        $this->assertEqualsCanonicalizing($miss, $hit);
    }

    #[Test]
    public function a_cache_tag_hit_without_stored_tags_depends_on_everything(): void
    {
        // A fragment cached before the addon was installed: nothing says what it
        // read, so the page must clear on any save until it renders again.
        view('fragments.legacy')->render();
        Cache::forget('legacy'.FragmentCache::SIBLING_SUFFIX);

        $this->assertSame(['*'], $this->tagsRecordedDuring(fn () => view('fragments.legacy')->render()));
    }

    #[Test]
    public function the_blade_cache_directive_replays_its_dependencies(): void
    {
        $template = "@cache('blade-list'){{ \\Statamic\\Facades\\Entry::query()->where('collection', 'articles')->count() }}@endcache";

        $miss = $this->tagsRecordedDuring(fn () => Blade::render($template));
        $hit = $this->tagsRecordedDuring(fn () => Blade::render($template));

        $this->assertSame(['collection:articles'], $miss);
        $this->assertSame($miss, $hit);
        $this->assertSame('1', trim(Blade::render($template)));
    }
}
