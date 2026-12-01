<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Multisite;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Statamic;

/**
 * What a render records on a multisite install. Each test is a read that, before
 * site-awareness, made a page depend on far more than it showed — or, for terms,
 * on the wrong thing.
 */
final class RecordsPerSiteTest extends MultisiteTestCase
{
    #[Test]
    public function an_entries_field_on_a_secondary_site_records_the_localization_not_the_collection(): void
    {
        // The entries fieldtype localizes every referenced entry with in($site),
        // which queries `origin = {id}`. That used to read as a list query and
        // record the whole collection on every page of every non-default site.
        Collection::make('articles')->sites(['nl', 'en'])->save();
        Collection::make('pages')->sites(['nl', 'en'])->save();
        $this->blueprint('collections.pages', 'page', [
            'related' => ['type' => 'entries', 'collections' => ['articles']],
        ]);

        $nl = tap(Entry::make()->collection('articles')->locale('nl')->slug('een')->data(['title' => 'Een']))->save();
        $en = tap($nl->makeLocalization('en')->slug('one')->data(['title' => 'One']))->save();

        $page = tap(Entry::make()->collection('pages')->locale('nl')->slug('home')->data(['title' => 'Home', 'related' => [$nl->id()]]))->save();
        $pageEn = tap($page->makeLocalization('en')->slug('home'))->save();

        $this->freshRequest('en');

        $tags = $this->tagsRecordedDuring(fn () => $pageEn->augmentedValue('related')->value()->get()->map->id()->all());

        $this->assertContains("entry:{$en->id()}", $tags);
        $this->assertContains("origin:{$nl->id()}", $tags);
        $this->assertEmpty(array_filter($tags, fn (string $tag): bool => str_starts_with($tag, 'collection:')), implode(', ', $tags));
    }

    #[Test]
    public function a_listing_records_its_collection_for_the_queried_site_only(): void
    {
        Collection::make('articles')->sites(['nl', 'en'])->save();
        Entry::make()->collection('articles')->locale('nl')->slug('een')->data(['title' => 'Een'])->save();

        $this->freshRequest('nl');

        $tags = $this->tagsRecordedDuring(fn () => Statamic::tag('collection:articles')->fetch());

        $this->assertContains('collection:articles@nl', $tags);
        $this->assertNotContains('collection:articles', $tags);
        $this->assertNotContains('collection:articles@en', $tags);
    }

    #[Test]
    public function a_query_across_sites_records_the_plain_list_tag(): void
    {
        Collection::make('articles')->sites(['nl', 'en'])->save();

        $tags = $this->tagsRecordedDuring(fn () => Entry::query()->where('collection', 'articles')->get());

        $this->assertContains('collection:articles', $tags);
    }

    #[Test]
    public function an_hreflang_link_to_another_site_does_not_record_that_sites_whole_tree(): void
    {
        // Working out a structured entry's URL validates its site's collection
        // tree, which reads every entry in the collection. An hreflang block does
        // that for every other site on every page — and pinned the collection's
        // list tag to all of them, so any page save cleared the entire site.
        $collection = tap(Collection::make('pages')->sites(['nl', 'en'])->routes('{parent_uri}/{slug}')->structureContents(['max_depth' => 3]))->save();

        $home = tap(Entry::make()->collection('pages')->locale('nl')->slug('home')->data(['title' => 'Home']))->save();
        $about = tap(Entry::make()->collection('pages')->locale('nl')->slug('over-ons')->data(['title' => 'Over ons']))->save();
        $aboutEn = tap($about->makeLocalization('en')->slug('about'))->save();
        $homeEn = tap($home->makeLocalization('en')->slug('home'))->save();

        $collection->structure()->in('nl')->tree([['entry' => $home->id()], ['entry' => $about->id()]])->save();
        $collection->structure()->in('en')->tree([['entry' => $homeEn->id()], ['entry' => $aboutEn->id()]])->save();

        $this->freshRequest('nl');

        $tags = $this->tagsRecordedDuring(fn () => $about->in('en')->url());

        $this->assertSame('/en/about', $about->in('en')->url());
        $this->assertContains("entry:{$aboutEn->id()}", $tags);
        $this->assertEmpty(array_filter($tags, fn (string $tag): bool => str_starts_with($tag, 'collection:pages')), implode(', ', $tags));
    }

    #[Test]
    public function a_localized_term_is_recorded_by_its_id_not_its_localized_slug(): void
    {
        Taxonomy::make('topics')->sites(['nl', 'en'])->save();
        Term::make('nieuws')->taxonomy('topics')
            ->dataForLocale('nl', ['title' => 'Nieuws'])
            ->dataForLocale('en', ['title' => 'News', 'slug' => 'news'])
            ->save();

        $this->freshRequest('en');

        $tags = $this->tagsRecordedDuring(
            fn () => Term::query()->where('id', 'topics::nieuws')->where('site', 'en')->get()->map->title()->all(),
        );

        $this->assertSame(['term:topics::nieuws'], $tags);
    }

    #[Test]
    public function a_global_is_recorded_for_the_site_whose_values_were_read(): void
    {
        $set = tap(GlobalSet::make('footer')->sites(['nl' => null, 'en' => 'nl']))->save();
        $set->in('nl')->data(['phone' => '010'])->save();
        $set->in('en')->data([])->save();

        $this->freshRequest('en');

        $tags = $this->tagsRecordedDuring(fn () => GlobalSet::find('footer')->in('en')->phone);

        $this->assertSame(['global:footer@en'], $tags);
    }

    #[Test]
    public function the_nav_tag_records_the_tree_of_the_site_it_renders(): void
    {
        Nav::make('main')->title('Main')->save();
        Nav::find('main')->makeTree('en', [])->save();

        $this->freshRequest('en');

        $tags = $this->tagsRecordedDuring(fn () => Statamic::tag('nav:main')->fetch());

        $this->assertSame(['nav:main@en'], $tags);
    }
}
