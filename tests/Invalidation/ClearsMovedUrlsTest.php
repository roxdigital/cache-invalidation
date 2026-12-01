<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Invalidation;

use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Tests\Concerns\SeedsStaticCache;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

/**
 * Pages that link to an entry carry its item tag, not the structure its URL came
 * from — recording the structure made every page with a link depend on every
 * page. These pin the replacement: the saves that move URLs without saving the
 * moved entries still clear the pages linking to them, and nothing else.
 */
final class ClearsMovedUrlsTest extends TestCase
{
    use SeedsStaticCache;

    private \Statamic\Contracts\Entries\Collection $pages;

    private \Statamic\Contracts\Entries\Entry $services;

    private \Statamic\Contracts\Entries\Entry $audit;

    private \Statamic\Contracts\Entries\Entry $contact;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pages = tap(Collection::make('pages')->routes('{parent_uri}/{slug}')->structureContents(['max_depth' => 3]))->save();

        $this->services = $this->page('services');
        $this->audit = $this->page('audit');
        $this->contact = $this->page('contact');

        $this->tree([
            ['entry' => $this->services->id(), 'children' => [['entry' => $this->audit->id()]]],
            ['entry' => $this->contact->id()],
        ]);
    }

    #[Test]
    public function renaming_a_parent_clears_pages_linking_to_its_children(): void
    {
        $this->assertSame('/services/audit', $this->audit->fresh()->url());

        $this->cache('/links-to-audit', ["entry:{$this->audit->id()}"]);
        $this->cache('/links-to-contact', ["entry:{$this->contact->id()}"]);

        Entry::find($this->services->id())->slug('diensten')->save();

        $this->assertCachedIs(['/links-to-contact']);
    }

    #[Test]
    public function saving_a_parent_without_renaming_it_leaves_links_to_its_children_alone(): void
    {
        $this->cache('/links-to-audit', ["entry:{$this->audit->id()}"]);

        Entry::find($this->services->id())->set('intro', 'New intro')->save();

        $this->assertCachedIs(['/links-to-audit']);
    }

    #[Test]
    public function moving_a_branch_clears_pages_linking_to_every_entry_in_it(): void
    {
        $this->cache('/links-to-services', ["entry:{$this->services->id()}"]);
        $this->cache('/links-to-audit', ["entry:{$this->audit->id()}"]);
        $this->cache('/links-to-contact', ["entry:{$this->contact->id()}"]);

        // services, with audit underneath it, moves below contact.
        $this->tree([
            ['entry' => $this->contact->id(), 'children' => [
                ['entry' => $this->services->id(), 'children' => [['entry' => $this->audit->id()]]],
            ]],
        ]);

        $this->assertCachedIs(['/links-to-contact']);
    }

    #[Test]
    public function reordering_siblings_does_not_clear_links_whose_urls_stay_the_same(): void
    {
        $this->cache('/links-to-audit', ["entry:{$this->audit->id()}"]);
        $this->cache('/listing', ['collection:pages']);

        $this->tree([
            ['entry' => $this->contact->id()],
            ['entry' => $this->services->id(), 'children' => [['entry' => $this->audit->id()]]],
        ]);

        // The order changed, so the listing clears; no URL did.
        $this->assertCachedIs(['/links-to-audit']);
    }

    #[Test]
    public function renaming_a_mount_clears_pages_linking_to_entries_of_the_mounted_collection(): void
    {
        $articles = tap(Collection::make('articles')->routes('{mount}/{slug}')->mount($this->services->id()))->save();
        $article = tap(Entry::make()->collection('articles')->slug('news')->data(['title' => 'News']))->save();

        $this->assertSame('/services/news', $article->fresh()->url());
        $this->assertSame('articles', $articles->handle());

        $this->cache('/links-to-article', ["entry:{$article->id()}"]);
        $this->cache('/unrelated', ['entry:someone-else']);

        Entry::find($this->services->id())->slug('diensten')->save();

        $this->assertCachedIs(['/unrelated']);
    }

    private function page(string $slug): \Statamic\Contracts\Entries\Entry
    {
        return tap(Entry::make()->collection('pages')->slug($slug)->data(['title' => ucfirst($slug)]))->save();
    }

    /**
     * @param  list<array<string, mixed>>  $tree
     */
    private function tree(array $tree): void
    {
        Collection::find('pages')->structure()->in('default')->tree($tree)->save();
    }
}
