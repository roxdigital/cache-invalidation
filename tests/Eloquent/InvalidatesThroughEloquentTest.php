<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;

/**
 * End-to-end through statamic/eloquent-driver: real saves, real invalidation,
 * the same outcomes as on the Stache.
 */
final class InvalidatesThroughEloquentTest extends EloquentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Collection::make('articles')->save();
    }

    #[Test]
    public function saving_an_entry_clears_pages_showing_or_listing_it(): void
    {
        $entry = tap(Entry::make()->collection('articles')->slug('one')->data(['title' => 'One']))->save();

        $this->cache('/detail', ["entry:{$entry->id()}"]);
        $this->cache('/overview', ['collection:articles']);
        $this->cache('/unrelated', ['collection:pages']);

        Entry::find($entry->id())->data(['title' => 'Changed'])->save();

        $this->assertCachedIs(['/unrelated']);
    }

    #[Test]
    public function renaming_a_parent_clears_pages_linking_to_its_children(): void
    {
        // The driver keeps no original state on an entry, so the stored slug is
        // read from its model before the write.
        $pages = tap(Collection::make('pages')->routes('{parent_uri}/{slug}')->structureContents(['max_depth' => 3]))->save();

        $parent = tap(Entry::make()->collection('pages')->slug('services')->data(['title' => 'Services']))->save();
        $child = tap(Entry::make()->collection('pages')->slug('audit')->data(['title' => 'Audit']))->save();
        $other = tap(Entry::make()->collection('pages')->slug('contact')->data(['title' => 'Contact']))->save();

        $pages->structure()->in('default')->tree([
            ['entry' => $parent->id(), 'children' => [['entry' => $child->id()]]],
            ['entry' => $other->id()],
        ])->save();

        $this->cache('/links-to-audit', ["entry:{$child->id()}"]);
        $this->cache('/links-to-contact', ["entry:{$other->id()}"]);

        Blink::flush();
        Entry::find($parent->id())->slug('diensten')->save();

        $this->assertCachedIs(['/links-to-contact']);
    }

    #[Test]
    public function saving_a_parent_without_renaming_it_leaves_links_to_its_children_alone(): void
    {
        $pages = tap(Collection::make('pages')->routes('{parent_uri}/{slug}')->structureContents(['max_depth' => 3]))->save();

        $parent = tap(Entry::make()->collection('pages')->slug('services')->data(['title' => 'Services']))->save();
        $child = tap(Entry::make()->collection('pages')->slug('audit')->data(['title' => 'Audit']))->save();

        $pages->structure()->in('default')->tree([
            ['entry' => $parent->id(), 'children' => [['entry' => $child->id()]]],
        ])->save();

        $this->cache('/links-to-audit', ["entry:{$child->id()}"]);

        Blink::flush();
        Entry::find($parent->id())->set('intro', 'New')->save();

        $this->assertCachedIs(['/links-to-audit']);
    }

    #[Test]
    public function saving_a_term_clears_pages_showing_it(): void
    {
        Taxonomy::make('topics')->save();
        Term::make('news')->taxonomy('topics')->data(['title' => 'News'])->save();

        $this->cache('/shows-news', ['term:topics::news']);
        $this->cache('/unrelated', ['term:topics::other']);

        Term::find('topics::news')->in('default')->set('title', 'Changed')->save();

        $this->assertCachedIs(['/unrelated']);
    }

    #[Test]
    public function saving_globals_clears_pages_reading_them(): void
    {
        $set = tap(GlobalSet::make('footer'))->save();
        $set->makeLocalization('default')->data(['phone' => '123'])->save();

        $this->cache('/reads-footer', ['global:footer']);
        $this->cache('/reads-seo', ['global:seo']);

        GlobalSet::find('footer')->in('default')->data(['phone' => '456'])->save();

        $this->assertCachedIs(['/reads-seo']);
    }

    #[Test]
    public function saving_a_nav_tree_clears_pages_rendering_the_nav(): void
    {
        Nav::make('main')->title('Main')->save();
        Nav::find('main')->makeTree('default', [])->save();

        $this->cache('/with-menu', ['nav:main']);
        $this->cache('/without', ['nav:footer']);

        Nav::find('main')->in('default')->tree([])->save();

        $this->assertCachedIs(['/without']);
    }
}
