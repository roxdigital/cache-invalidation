<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Graph;

use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\Connection;

/**
 * The graph in Redis, for deploys where web and queue run on different machines
 * and a SQLite file cannot be shared, and where a database round trip per save
 * is not wanted.
 *
 * Layout, under the configured prefix:
 *
 *   urls          hash   sha1(url) -> url
 *   url:{sha1}    set    the tags a URL depends on
 *   tag:{tag}     set    the sha1 of every URL depending on the tag
 *   tags          set    every tag that has at least one URL
 *
 * Both directions are stored, so `urlsFor()` is one SMEMBERS per tag and
 * re-recording a URL can drop exactly the tags it no longer reads without
 * scanning anything. Nothing here uses SCAN or KEYS, which also means nothing
 * depends on how the client applies its own key prefix.
 *
 * Two renders of the same URL recording at the same instant could leave the
 * URL listed under a tag it no longer reads. That only ever over-invalidates,
 * and the next prune or flush removes it.
 */
final class RedisGraph implements DependencyGraph
{
    /**
     * Keys per pipeline. Keeps a single round trip from growing without bound
     * on a site with tens of thousands of cached pages.
     */
    private const CHUNK = 500;

    public function __construct(
        private readonly Factory $redis,
        private readonly ?string $connection,
        private readonly string $prefix,
    ) {}

    public function record(string $url, array $tags): void
    {
        $tags = array_values(array_unique(array_filter($tags, static fn (string $tag): bool => $tag !== '')));

        if ($tags === []) {
            $this->forget($url);

            return;
        }

        $hash = $this->hash($url);
        $redis = $this->redis();

        $removed = array_values(array_diff($redis->smembers($this->urlKey($hash)), $tags));

        $redis->transaction(function ($transaction) use ($url, $hash, $tags, $removed): void {
            $transaction->hset($this->prefix.'urls', $hash, $url);
            $transaction->del($this->urlKey($hash));
            $transaction->sadd($this->urlKey($hash), ...$tags);
            $transaction->sadd($this->prefix.'tags', ...$tags);

            foreach ($tags as $tag) {
                $transaction->sadd($this->tagKey($tag), $hash);
            }

            foreach ($removed as $tag) {
                $transaction->srem($this->tagKey($tag), $hash);
            }
        });

        $this->dropEmptyTags($removed);
    }

    public function urlsFor(array $tags): array
    {
        $tags = array_values(array_unique(array_filter($tags, static fn (string $tag): bool => $tag !== '')));

        if ($tags === []) {
            return [];
        }

        $hashes = [];

        foreach (array_chunk($tags, self::CHUNK) as $chunk) {
            $results = $this->redis()->pipeline(function ($pipe) use ($chunk): void {
                foreach ($chunk as $tag) {
                    $pipe->smembers($this->tagKey($tag));
                }
            });

            foreach ($results as $members) {
                foreach ($members as $hash) {
                    $hashes[$hash] = true;
                }
            }
        }

        return array_values(array_filter($this->urlsOf(array_keys($hashes))));
    }

    public function tagsFor(string $url): array
    {
        $tags = $this->redis()->smembers($this->urlKey($this->hash($url)));

        sort($tags, SORT_STRING);

        return array_values($tags);
    }

    public function forget(string $url): void
    {
        $this->forgetHash($this->hash($url));
    }

    public function untracked(array $urls): array
    {
        $tracked = [];

        foreach (array_chunk($urls, self::CHUNK) as $chunk) {
            $hashes = array_map($this->hash(...), $chunk);

            foreach ($this->urlsOf($hashes) as $i => $found) {
                if ($found !== null) {
                    $tracked[$hashes[$i]] = true;
                }
            }
        }

        return array_values(array_filter(
            $urls,
            fn (string $url): bool => ! isset($tracked[$this->hash($url)]),
        ));
    }

    public function urls(): array
    {
        $urls = array_values($this->redis()->hgetall($this->prefix.'urls') ?: []);

        sort($urls, SORT_STRING);

        return $urls;
    }

    public function prune(array $keepUrls): int
    {
        $keep = [];

        foreach ($keepUrls as $url) {
            $keep[$this->hash($url)] = true;
        }

        $removed = 0;

        foreach (array_keys($this->redis()->hgetall($this->prefix.'urls') ?: []) as $hash) {
            if (! isset($keep[$hash])) {
                $removed += $this->forgetHash((string) $hash);
            }
        }

        return $removed;
    }

    /**
     * Redis frees what it deletes, so there is nothing to reclaim.
     */
    public function compact(): void {}

    public function flush(): void
    {
        $redis = $this->redis();

        $urlKeys = array_map(
            fn ($hash): string => $this->urlKey((string) $hash),
            array_keys($redis->hgetall($this->prefix.'urls') ?: []),
        );

        $tagKeys = array_map(
            fn ($tag): string => $this->tagKey((string) $tag),
            $redis->smembers($this->prefix.'tags'),
        );

        foreach (array_chunk([...$urlKeys, ...$tagKeys], self::CHUNK) as $chunk) {
            $redis->del(...$chunk);
        }

        $redis->del($this->prefix.'urls', $this->prefix.'tags');
    }

    public function stats(): array
    {
        $redis = $this->redis();

        $rows = 0;

        foreach (array_chunk(array_keys($redis->hgetall($this->prefix.'urls') ?: []), self::CHUNK) as $chunk) {
            $counts = $redis->pipeline(function ($pipe) use ($chunk): void {
                foreach ($chunk as $hash) {
                    $pipe->scard($this->urlKey((string) $hash));
                }
            });

            $rows += (int) array_sum($counts);
        }

        return [
            'urls' => (int) $redis->hlen($this->prefix.'urls'),
            'tags' => (int) $redis->scard($this->prefix.'tags'),
            'rows' => $rows,
        ];
    }

    /**
     * @return int  Tags the URL had, which is the number of rows it took up.
     */
    private function forgetHash(string $hash): int
    {
        $redis = $this->redis();
        $tags = $redis->smembers($this->urlKey($hash));

        $redis->transaction(function ($transaction) use ($hash, $tags): void {
            $transaction->hdel($this->prefix.'urls', $hash);
            $transaction->del($this->urlKey($hash));

            foreach ($tags as $tag) {
                $transaction->srem($this->tagKey($tag), $hash);
            }
        });

        $this->dropEmptyTags($tags);

        return count($tags);
    }

    /**
     * Redis deletes an emptied set by itself, but the `tags` index would keep the
     * name, which inflates stats and makes flush() delete keys that are not there.
     *
     * @param  list<string>  $tags
     */
    private function dropEmptyTags(array $tags): void
    {
        if ($tags === []) {
            return;
        }

        $redis = $this->redis();

        $sizes = $redis->pipeline(function ($pipe) use ($tags): void {
            foreach ($tags as $tag) {
                $pipe->scard($this->tagKey($tag));
            }
        });

        $empty = [];

        foreach (array_values($tags) as $i => $tag) {
            if ((int) $sizes[$i] === 0) {
                $empty[] = $tag;
            }
        }

        if ($empty !== []) {
            $redis->srem($this->prefix.'tags', ...$empty);
        }
    }

    /**
     * @param  list<string>  $hashes
     * @return list<?string>  In the order given; null where the URL is unknown.
     */
    private function urlsOf(array $hashes): array
    {
        $urls = [];

        foreach (array_chunk($hashes, self::CHUNK) as $chunk) {
            foreach ($this->redis()->hmget($this->prefix.'urls', $chunk) as $url) {
                $urls[] = $url === false || $url === null ? null : (string) $url;
            }
        }

        return $urls;
    }

    private function redis(): Connection
    {
        return $this->redis->connection($this->connection);
    }

    private function urlKey(string $hash): string
    {
        return $this->prefix.'url:'.$hash;
    }

    private function tagKey(string $tag): string
    {
        return $this->prefix.'tag:'.$tag;
    }

    private function hash(string $url): string
    {
        return sha1($url);
    }
}
