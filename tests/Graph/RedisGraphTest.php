<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Graph;

use Illuminate\Support\Facades\Redis;
use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Graph\RedisGraph;
use RoxDigital\CacheInvalidation\Tests\TestCase;

/**
 * What only the Redis driver has to get right. The shared graph behaviour is
 * covered by running the whole suite against it; see TestCase.
 *
 *     CACHE_INVALIDATION_TEST_DRIVER=redis composer test
 */
final class RedisGraphTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('CACHE_INVALIDATION_TEST_DRIVER') !== 'redis') {
            $this->markTestSkipped('Run with CACHE_INVALIDATION_TEST_DRIVER=redis.');
        }
    }

    #[Test]
    public function the_driver_is_selected_from_config(): void
    {
        $this->assertInstanceOf(RedisGraph::class, $this->graph);
    }

    #[Test]
    public function a_tag_a_page_stops_reading_stops_matching_it_and_leaves_the_index(): void
    {
        $this->graph->record('https://site.test/a', ['entry:1', 'entry:2']);
        $this->graph->record('https://site.test/a', ['entry:2']);

        $this->assertSame([], $this->graph->urlsFor(['entry:1']));
        $this->assertSame(['https://site.test/a'], $this->graph->urlsFor(['entry:2']));

        // The index of known tags is what stats() counts, so a dropped tag must
        // leave it, or the number only ever grows.
        $this->assertSame(['urls' => 1, 'tags' => 1, 'rows' => 1], $this->graph->stats());
    }

    #[Test]
    public function a_tag_shared_with_another_page_stays_when_one_page_leaves_it(): void
    {
        $this->graph->record('https://site.test/a', ['global:footer']);
        $this->graph->record('https://site.test/b', ['global:footer']);

        $this->graph->forget('https://site.test/a');

        $this->assertSame(['https://site.test/b'], $this->graph->urlsFor(['global:footer']));
        $this->assertSame(1, $this->graph->stats()['tags']);
    }

    #[Test]
    public function forgetting_the_last_page_of_a_tag_leaves_no_keys_behind(): void
    {
        $this->graph->record('https://site.test/a', ['entry:1', 'global:footer']);
        $this->graph->forget('https://site.test/a');
        $this->graph->forget('https://site.test/a');

        $this->assertSame([], Redis::connection()->keys('cache_invalidation_test:*'));
    }

    #[Test]
    public function flush_removes_everything_it_wrote_and_nothing_it_did_not(): void
    {
        $redis = Redis::connection();
        $redis->set('somebody_elses:key', 'kept');

        $this->graph->record('https://site.test/a', ['entry:1']);
        $this->graph->record('https://site.test/b', ['entry:2', 'global:footer']);

        $this->graph->flush();

        $this->assertSame([], $redis->keys('cache_invalidation_test:*'));
        $this->assertSame('kept', $redis->get('somebody_elses:key'));

        $redis->del('somebody_elses:key');
    }

    #[Test]
    public function two_sites_with_different_prefixes_do_not_see_each_other(): void
    {
        $other = new RedisGraph(app('redis'), null, 'cache_invalidation_test_other:');

        $other->flush();
        $this->graph->record('https://one.test/a', ['global:footer']);
        $other->record('https://two.test/a', ['global:footer']);

        $this->assertSame(['https://one.test/a'], $this->graph->urlsFor(['global:footer']));
        $this->assertSame(['https://two.test/a'], $other->urlsFor(['global:footer']));

        $this->graph->flush();

        $this->assertSame(['https://two.test/a'], $other->urls());

        $other->flush();
    }

    #[Test]
    public function lookups_larger_than_one_pipeline_still_find_every_page(): void
    {
        $tags = [];
        $urls = [];

        for ($i = 0; $i < 1200; $i++) {
            $urls[] = "https://site.test/page-{$i}";
            $tags[] = "entry:{$i}";
            $this->graph->record($urls[$i], ["entry:{$i}", 'global:footer']);
        }

        $this->assertCount(1200, $this->graph->urlsFor($tags));
        $this->assertCount(1200, $this->graph->urlsFor(['global:footer']));
        $this->assertSame([], $this->graph->untracked($urls));
        $this->assertCount(1200, $this->graph->untracked(array_map(fn (string $u): string => $u.'?x', $urls)));
    }

    #[Test]
    public function a_lookup_ignores_a_page_that_was_forgotten_between_the_two_reads(): void
    {
        $this->graph->record('https://site.test/a', ['entry:1']);

        // Leave the tag set pointing at a URL that is gone, as a concurrent
        // forget() between the two reads of urlsFor() would.
        Redis::connection()->hdel('cache_invalidation_test:urls', sha1('https://site.test/a'));

        $this->assertSame([], $this->graph->urlsFor(['entry:1']));
    }
}
