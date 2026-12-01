<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Invalidation;

use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Invalidation\UriChanges;
use RoxDigital\CacheInvalidation\Tests\Concerns\SeedsStaticCache;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;

/**
 * Stale-page cases found reviewing the 2.1 changes, each pinned so it cannot
 * come back.
 */
final class ReviewRegressionsTest extends TestCase
{
    use SeedsStaticCache;

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('view.paths', [dirname(__DIR__).'/__fixtures__/views']);
    }

    #[Test]
    public function a_children_listing_records_the_collection_and_clears_when_a_child_changes(): void
    {
        // Children extends Tags\\Structure, not Tags\\Nav. Its only recorded read
        // was tree validation; once that stopped counting, it recorded nothing a
        // child's save resolved.
        [$services, $audit] = $this->servicesWithChild();

        Blink::flush();

        $tags = $this->tagsRecordedDuring(fn () => $this->assertStringContainsString('[Audit]', view('fragments.children')->render()));

        $this->assertContains('collection:pages', $tags);

        $this->cache('/services', $tags);

        Entry::find($audit->id())->set('title', 'Audit & assurance')->save();

        $this->assertCachedIs([]);
    }

    #[Test]
    public function renaming_an_ancestor_of_a_mount_clears_links_to_the_mounted_entries(): void
    {
        $pages = tap(Collection::make('pages')->routes('{parent_uri}/{slug}')->structureContents(['max_depth' => 3]))->save();

        $about = tap(Entry::make()->collection('pages')->slug('about')->data(['title' => 'About']))->save();
        $news = tap(Entry::make()->collection('pages')->slug('news')->data(['title' => 'News']))->save();
        $pages->structure()->in('default')->tree([['entry' => $about->id(), 'children' => [['entry' => $news->id()]]]])->save();

        Collection::make('blog')->routes('{mount}/{slug}')->mount($news->id())->save();
        $post = tap(Entry::make()->collection('blog')->slug('post')->data(['title' => 'Post']))->save();

        $this->assertSame('/about/news/post', $post->fresh()->url());

        $this->cache('/links-to-post', ["entry:{$post->id()}"]);
        $this->cache('/unrelated', ['entry:someone-else']);

        Entry::find($about->id())->slug('over')->save();

        $this->assertCachedIs(['/unrelated']);
    }

    #[Test]
    public function moving_a_mount_in_the_tree_clears_links_to_the_mounted_entries(): void
    {
        $pages = tap(Collection::make('pages')->routes('{parent_uri}/{slug}')->structureContents(['max_depth' => 3]))->save();

        $about = tap(Entry::make()->collection('pages')->slug('about')->data(['title' => 'About']))->save();
        $news = tap(Entry::make()->collection('pages')->slug('news')->data(['title' => 'News']))->save();
        $pages->structure()->in('default')->tree([['entry' => $about->id(), 'children' => [['entry' => $news->id()]]]])->save();

        Collection::make('blog')->routes('{mount}/{slug}')->mount($news->id())->save();
        $post = tap(Entry::make()->collection('blog')->slug('post')->data(['title' => 'Post']))->save();

        $this->cache('/links-to-post', ["entry:{$post->id()}"]);

        Collection::find('pages')->structure()->in('default')->tree([['entry' => $about->id()], ['entry' => $news->id()]])->save();

        $this->assertCachedIs([]);
    }

    #[Test]
    public function plucking_or_counting_pinned_entries_records_them(): void
    {
        // pluck() and count() read values without building entries, so nothing
        // downstream records item tags for them.
        Collection::make('articles')->save();
        $one = tap(Entry::make()->collection('articles')->slug('one')->data(['title' => 'One']))->save()->id();

        $this->assertSame(["entry:{$one}"], $this->tagsRecordedDuring(fn () => Entry::query()->whereIn('id', [$one])->pluck('title')));
        $this->assertSame(["entry:{$one}"], $this->tagsRecordedDuring(fn () => Entry::query()->whereIn('id', [$one])->count()));
        $this->assertContains('collection:articles', $this->tagsRecordedDuring(fn () => Entry::query()->where('collection', 'articles')->pluck('uri')));
    }

    #[Test]
    public function changes_noted_before_a_delayed_job_runs_are_merged_not_overwritten(): void
    {
        Collection::make('articles')->save();
        $first = tap(Entry::make()->collection('articles')->slug('first')->data(['title' => 'First']))->save();
        $second = tap(Entry::make()->collection('articles')->slug('second')->data(['title' => 'Second']))->save();
        $entry = tap(Entry::make()->collection('articles')->slug('one')->origin($first->id())->data(['title' => 'One']))->save();

        $changes = app(UriChanges::class);
        $changes->pull(Entry::find($entry->id()));

        // A rename, then a re-point, both before the queued job gets to them.
        $renamed = Entry::find($entry->id())->slug('renamed');
        $changes->rememberStoredState(new EntrySaving($renamed));

        $repointed = Entry::find($entry->id())->origin($second->id());
        $changes->rememberStoredState(new EntrySaving($repointed));

        $this->assertSame(['slug' => true, 'origins' => [$first->id()]], $changes->pull($repointed));
    }

    /**
     * @return array{0: \Statamic\Contracts\Entries\Entry, 1: \Statamic\Contracts\Entries\Entry}
     */
    private function servicesWithChild(): array
    {
        $pages = tap(Collection::make('pages')->routes('{parent_uri}/{slug}')->structureContents(['max_depth' => 3]))->save();

        $services = tap(Entry::make()->collection('pages')->slug('services')->data(['title' => 'Services']))->save();
        $audit = tap(Entry::make()->collection('pages')->slug('audit')->data(['title' => 'Audit']))->save();

        $pages->structure()->in('default')->tree([['entry' => $services->id(), 'children' => [['entry' => $audit->id()]]]])->save();

        return [$services, $audit];
    }
}
