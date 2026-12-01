<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Facades\CacheTags;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Form;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Statamic;

/**
 * The same reads as the Stache recording tests, through statamic/eloquent-driver:
 * the tags a page carries must not depend on where content is stored.
 */
final class RecordsThroughEloquentTest extends EloquentTestCase
{
    private string $one;

    private string $two;

    protected function setUp(): void
    {
        parent::setUp();

        Collection::make('articles')->save();

        $this->one = tap(Entry::make()->collection('articles')->slug('one')->data(['title' => 'One']))->save()->id();
        $this->two = tap(Entry::make()->collection('articles')->slug('two')->data(['title' => 'Two']))->save()->id();

        Blink::flush();
    }

    #[Test]
    public function finding_an_entry_records_only_that_entry(): void
    {
        $this->assertSame(["entry:{$this->one}"], $this->tagsRecordedDuring(fn () => Entry::find($this->one)));
    }

    #[Test]
    public function a_repeated_find_is_recorded_even_when_the_driver_serves_it_from_blink(): void
    {
        // The driver memoises find() for the rest of the request. A first lookup
        // made while recording was suppressed (a nav, URL resolution) used to
        // leave the later, rendered lookup unrecorded.
        CacheTags::withoutRecording(fn () => Entry::find($this->one));

        $this->assertSame(["entry:{$this->one}"], $this->tagsRecordedDuring(fn () => Entry::find($this->one)));
    }

    #[Test]
    public function an_id_lookup_records_only_the_entries_it_returned(): void
    {
        $tags = $this->tagsRecordedDuring(fn () => Entry::query()->whereIn('id', [$this->one])->get());

        $this->assertSame(["entry:{$this->one}"], $tags);
    }

    #[Test]
    public function a_listing_records_the_collection_and_what_it_returned(): void
    {
        $tags = $this->tagsRecordedDuring(fn () => Entry::query()->where('collection', 'articles')->orderBy('slug')->limit(1)->get());

        $this->assertContains('collection:articles', $tags);
        $this->assertContains("entry:{$this->one}", $tags);
        $this->assertNotContains("entry:{$this->two}", $tags);
    }

    #[Test]
    public function count_and_exists_record_the_list_tag(): void
    {
        $this->assertContains('collection:articles', $this->tagsRecordedDuring(fn () => Entry::query()->where('collection', 'articles')->count()));
        $this->assertContains('collection:articles', $this->tagsRecordedDuring(fn () => Entry::query()->where('collection', 'articles')->exists()));
    }

    #[Test]
    public function an_unscoped_query_records_every_collection(): void
    {
        Collection::make('pages')->save();

        $tags = $this->tagsRecordedDuring(fn () => Entry::query()->where('title', 'One')->get());

        $this->assertContains('collection:articles', $tags);
        $this->assertContains('collection:pages', $tags);
    }

    #[Test]
    public function the_antlers_collection_tag_is_recorded(): void
    {
        $tags = $this->tagsRecordedDuring(fn () => Statamic::tag('collection:articles')->fetch());

        $this->assertContains('collection:articles', $tags);
        $this->assertContains("entry:{$this->one}", $tags);
    }

    #[Test]
    public function an_augmented_entries_field_records_only_the_referenced_entry(): void
    {
        $this->blueprint('collections.pages', 'page', [
            'block' => ['type' => 'entries', 'max_items' => 1, 'collections' => ['articles']],
        ]);

        Collection::make('pages')->save();

        $page = tap(Entry::make()->collection('pages')->slug('home')->data(['title' => 'Home', 'block' => [$this->one]]))->save();

        Blink::flush();

        $tags = $this->tagsRecordedDuring(function () use ($page): void {
            $resolved = $page->augmentedValue('block')->value();
            $resolved instanceof \Statamic\Contracts\Entries\Entry ? $resolved->id() : collect($resolved)->first();
        });

        $this->assertContains("entry:{$this->one}", $tags);
        $this->assertNotContains('collection:articles', $tags);
    }

    #[Test]
    public function terms_are_recorded_by_id_and_listings_by_taxonomy(): void
    {
        Taxonomy::make('topics')->save();
        Term::make('news')->taxonomy('topics')->data(['title' => 'News'])->save();
        Term::make('events')->taxonomy('topics')->data(['title' => 'Events'])->save();

        Blink::flush();

        $this->assertSame(['term:topics::news'], $this->tagsRecordedDuring(fn () => Term::find('topics::news')));

        $listing = $this->tagsRecordedDuring(fn () => Term::query()->where('taxonomy', 'topics')->get());

        $this->assertContains('taxonomy:topics', $listing);
        $this->assertContains('term:topics::events', $listing);
    }

    #[Test]
    public function a_global_is_recorded_when_a_value_is_read_not_when_it_is_fetched(): void
    {
        $set = tap(GlobalSet::make('footer'))->save();
        $set->makeLocalization('default')->data(['phone' => '123'])->save();

        $onFetch = $this->tagsRecordedDuring(fn () => GlobalSet::find('footer')->in('default'));
        $onRead = $this->tagsRecordedDuring(fn () => GlobalSet::find('footer')->in('default')->phone);

        $this->assertSame([], $onFetch);
        $this->assertSame(['global:footer'], $onRead);
    }

    #[Test]
    public function the_nav_tag_records_the_nav_and_not_the_pages_it_links_to(): void
    {
        Nav::make('main')->title('Main')->save();
        Nav::find('main')->makeTree('default', [['entry' => $this->one]])->save();

        Blink::flush();

        $tags = $this->tagsRecordedDuring(fn () => Statamic::tag('nav:main')->fetch());

        $this->assertContains('nav:main', $tags);
        $this->assertNotContains("entry:{$this->one}", $tags);
    }

    #[Test]
    public function resolving_a_form_records_it(): void
    {
        Form::make('contact')->title('Contact')->save();

        Blink::flush();

        $this->assertSame(['form:contact'], $this->tagsRecordedDuring(fn () => Form::find('contact')));
    }

    #[Test]
    public function an_asset_found_by_id_is_an_item_lookup(): void
    {
        // The driver resolves an id with a query on container, folder and
        // basename, which reads like a listing of the container.
        Storage::fake('test', ['url' => '/assets']);
        Storage::disk('test')->put('one.txt', 'one');
        AssetContainer::make('test')->disk('test')->save();
        Asset::make()->container('test')->path('one.txt')->save();

        Blink::flush();

        $this->assertSame(['asset:test::one.txt'], $this->tagsRecordedDuring(fn () => Asset::find('test::one.txt')));
    }

    #[Test]
    public function plucking_entry_columns_records_the_scope(): void
    {
        // The driver plucks entry columns straight from the database, skipping
        // get() and transform(); doesntExist() falls through __call().
        $this->assertContains('collection:articles', $this->tagsRecordedDuring(fn () => Entry::query()->where('collection', 'articles')->pluck('uri')));
        $this->assertContains('collection:articles', $this->tagsRecordedDuring(fn () => Entry::query()->where('collection', 'articles')->doesntExist()));
        $this->assertSame(["entry:{$this->one}"], $this->tagsRecordedDuring(fn () => Entry::query()->whereIn('id', [$this->one])->pluck('slug')));
    }

    #[Test]
    public function a_slug_without_a_taxonomy_is_not_an_item_lookup(): void
    {
        // A term with that slug can be created in any taxonomy.
        Taxonomy::make('tags')->save();
        Taxonomy::make('topics')->save();
        Term::make('php')->taxonomy('tags')->data(['title' => 'PHP'])->save();

        Blink::flush();

        $tags = $this->tagsRecordedDuring(fn () => Term::query()->where('slug', 'php')->get());

        $this->assertContains('taxonomy:tags', $tags);
        $this->assertContains('taxonomy:topics', $tags);
    }
}
