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

/**
 * End-to-end on a multisite install: content is saved for real and the cache is
 * asserted. Each test pins one of two things — a save in one site leaves the
 * other site's pages alone, or a save reaches every site that shows it.
 */
final class InvalidatesPerSiteTest extends MultisiteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Collection::make('articles')->sites(['nl', 'en'])->save();
    }

    #[Test]
    public function saving_an_english_article_leaves_dutch_listings_alone(): void
    {
        $nl = tap(Entry::make()->collection('articles')->locale('nl')->slug('een')->data(['title' => 'Een']))->save();
        $en = tap($nl->makeLocalization('en')->slug('one')->data(['title' => 'One']))->save();

        $this->cache('/en/overview', ['collection:articles@en']);
        $this->cache('/overview', ['collection:articles@nl']);
        $this->cache('/everything', ['collection:articles']);

        $en->data(['title' => 'One, edited'])->save();

        $this->assertCachedIs(['/overview']);
    }

    #[Test]
    public function saving_a_dutch_origin_reaches_english_pages_that_inherit_from_it(): void
    {
        // Statamic re-saves an origin's localizations, and each of those saves
        // resolves its own site's tags.
        $nl = tap(Entry::make()->collection('articles')->locale('nl')->slug('een')->data(['title' => 'Een']))->save();
        $en = tap($nl->makeLocalization('en')->slug('one'))->save();

        $this->cache('/en/overview', ['collection:articles@en']);
        $this->cache('/en/teaser', ["entry:{$en->id()}"]);
        $this->cache('/unrelated', ['collection:pages']);

        $nl->data(['title' => 'Een, bewerkt'])->save();

        $this->assertCachedIs(['/unrelated']);
    }

    #[Test]
    public function creating_a_localization_clears_pages_that_looked_it_up(): void
    {
        // A Dutch-only article referenced on an English page renders nothing
        // there yet. The page recorded `origin:` for the lookup that came back
        // empty; translating the article is what has to clear it.
        $nl = tap(Entry::make()->collection('articles')->locale('nl')->slug('een')->data(['title' => 'Een']))->save();

        $this->cache('/en/page', ["origin:{$nl->id()}"]);
        $this->cache('/en/unrelated', ['origin:someone-else']);

        $nl->makeLocalization('en')->slug('one')->save();

        $this->assertCachedIs(['/en/unrelated']);
    }

    #[Test]
    public function saving_a_dutch_term_clears_english_pages_showing_its_localization(): void
    {
        // The English localization has its own slug but inherits the rest. Tags
        // keyed on the localized slug never matched a Dutch save.
        Taxonomy::make('topics')->sites(['nl', 'en'])->save();
        $term = Term::make('nieuws')->taxonomy('topics')
            ->dataForLocale('nl', ['title' => 'Nieuws', 'intro' => 'Oud'])
            ->dataForLocale('en', ['slug' => 'news']);
        $term->save();

        $this->cache('/en/page', ['term:topics::nieuws']);
        $this->cache('/en/unrelated', ['term:topics::other']);

        Term::find('topics::nieuws')->in('nl')->set('intro', 'Nieuw')->save();

        $this->assertCachedIs(['/en/unrelated']);
    }

    #[Test]
    public function saving_origin_globals_reaches_the_sites_that_inherit_them(): void
    {
        $set = tap(GlobalSet::make('footer')->sites(['nl' => null, 'en' => 'nl']))->save();
        $set->in('nl')->data(['phone' => '010'])->save();
        $set->in('en')->data([])->save();

        $this->cache('/', ['global:footer@nl']);
        $this->cache('/en/', ['global:footer@en']);
        $this->cache('/en/other', ['global:seo@en']);

        GlobalSet::find('footer')->in('nl')->data(['phone' => '020'])->save();

        $this->assertCachedIs(['/en/other']);
    }

    #[Test]
    public function saving_globals_nothing_inherits_from_leaves_other_sites_alone(): void
    {
        $set = tap(GlobalSet::make('footer')->sites(['nl' => null, 'en' => 'nl']))->save();
        $set->in('nl')->data(['phone' => '010'])->save();
        $set->in('en')->data([])->save();

        $this->cache('/', ['global:footer@nl']);
        $this->cache('/en/', ['global:footer@en']);

        GlobalSet::find('footer')->in('en')->data(['phone' => '+31 10'])->save();

        $this->assertCachedIs(['/']);
    }

    #[Test]
    public function saving_one_sites_nav_tree_leaves_the_other_sites_menus_alone(): void
    {
        Nav::make('main')->title('Main')->save();
        Nav::find('main')->makeTree('nl', [])->save();

        $this->cache('/', ['nav:main@nl']);
        $this->cache('/en/', ['nav:main@en']);

        Nav::find('main')->in('en')?->tree([])->save() ?? Nav::find('main')->makeTree('en', [])->save();

        $this->assertCachedIs(['/']);
    }

    #[Test]
    public function graph_rows_recorded_before_scoping_still_clear(): void
    {
        // A site upgrading keeps its graph. Unscoped tags have to keep matching
        // until those pages render again.
        $nl = tap(Entry::make()->collection('articles')->locale('nl')->slug('een')->data(['title' => 'Een']))->save();

        $this->cache('/old-row', ['collection:articles']);

        $nl->data(['title' => 'Een, bewerkt'])->save();

        $this->assertCachedIs([]);
    }

    #[Test]
    public function graph_rows_carrying_a_localized_term_slug_still_clear(): void
    {
        // Before 2.1 a term was recorded under the slug of the locale it rendered
        // in. Those rows stay until their pages re-render.
        Taxonomy::make('topics')->sites(['nl', 'en'])->save();
        Term::make('nieuws')->taxonomy('topics')
            ->dataForLocale('nl', ['title' => 'Nieuws'])
            ->dataForLocale('en', ['slug' => 'news'])
            ->save();

        $this->cache('/en/old-row', ['term:topics::news']);
        $this->cache('/en/unrelated', ['term:topics::other']);

        Term::find('topics::nieuws')->in('nl')->set('title', 'Nieuws!')->save();

        $this->assertCachedIs(['/en/unrelated']);
    }
}
