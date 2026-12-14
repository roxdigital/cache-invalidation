<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Support;

use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Support\Inspector;
use RoxDigital\CacheInvalidation\Tag;
use RoxDigital\CacheInvalidation\Tests\Concerns\SeedsStaticCache;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\StaticCaching\Cacher;

final class InspectorTest extends TestCase
{
    use SeedsStaticCache;

    private Inspector $inspector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inspector = app(Inspector::class);
    }

    #[Test]
    public function a_cached_page_reports_its_tags(): void
    {
        $this->cache('/about', ['entry:1', 'global:footer']);
        $base = app(Cacher::class)->getBaseUrl();

        $page = $this->inspector->page($base.'/about');

        $this->assertTrue($page['cached']);
        $this->assertSame(['entry:1', 'global:footer'], $page['tags']);
    }

    #[Test]
    public function a_trailing_slash_does_not_hide_a_page(): void
    {
        $this->cache('/about', ['entry:1']);
        $base = app(Cacher::class)->getBaseUrl();

        $page = $this->inspector->page($base.'/about/');

        $this->assertTrue($page['cached']);
        $this->assertSame(['entry:1'], $page['tags']);
    }

    #[Test]
    public function a_page_that_was_never_rendered_has_no_tags_and_is_not_cached(): void
    {
        $page = $this->inspector->page('https://site.test/never');

        $this->assertFalse($page['cached']);
        $this->assertSame([], $page['tags']);
    }

    #[Test]
    public function an_entry_resolves_to_the_pages_that_would_clear(): void
    {
        Collection::make('pages')->save();
        $entry = tap(Entry::make()->collection('pages')->slug('about')->data(['title' => 'About']))->save();

        $this->cache('/about', [Tag::entry($entry->id())]);
        $this->cache('/other', ['entry:unrelated']);

        $result = $this->inspector->item($entry->id());

        $this->assertSame('entry: pages/about', $result['label']);
        $this->assertSame([app(Cacher::class)->getBaseUrl().'/about'], $result['urls']);
    }

    #[Test]
    public function an_overflowed_page_is_always_listed_as_affected(): void
    {
        $this->cache('/everything', [Tag::OVERFLOW]);
        $this->cache('/other', ['entry:unrelated']);

        $result = $this->inspector->item('api:reviews');

        $this->assertSame([app(Cacher::class)->getBaseUrl().'/everything'], $result['urls']);
    }

    #[Test]
    public function a_raw_tag_is_taken_at_face_value(): void
    {
        $this->cache('/reviews', ['api:reviews']);

        $result = $this->inspector->item('api:reviews');

        $this->assertSame('tag: api:reviews', $result['label']);
        $this->assertSame(['api:reviews'], $result['tags']);
        $this->assertCount(1, $result['urls']);
    }

    #[Test]
    public function something_that_is_not_content_resolves_to_nothing(): void
    {
        $this->assertNull($this->inspector->item('nonsense'));
    }

    #[Test]
    public function tags_are_grouped_by_what_they_name_in_a_stable_order(): void
    {
        $grouped = Inspector::group(['global:footer', 'entry:2', 'entry:1', 'plain']);

        $this->assertSame(['entry', 'global', 'other'], array_keys($grouped));
        $this->assertSame(['entry:2', 'entry:1'], $grouped['entry']);
    }
}
