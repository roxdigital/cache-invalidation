<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Graph;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Shared implementation for the sqlite and database drivers.
 *
 * Identity is a sha1 of the URL rather than the URL itself. MySQL cannot index a
 * TEXT column without a prefix length, and a prefix index would make the unique
 * constraint wrong for URLs that share their first 191 characters — which is
 * exactly what long query strings on the same path look like. The full URL is
 * kept alongside for display.
 */
abstract class SqlGraph implements DependencyGraph
{
    /**
     * Rows per insert. Comfortably inside SQLite's default parameter limit at
     * three bound values per row.
     */
    private const CHUNK = 500;

    /**
     * The database driver's tag column is a 191-character string, the longest
     * MySQL can index under utf8mb4. An asset tag carries a full path and can
     * exceed it, and in strict mode the insert then fails, the URL stays
     * untracked, and every save clears it. Longer tags are stored as a hash
     * instead — on write and on lookup alike, so they still match — on every
     * driver, so the graph is portable between them.
     */
    private const MAX_TAG_LENGTH = 191;

    abstract protected function connection(): ConnectionInterface;

    abstract protected function table(): string;

    public function record(string $url, array $tags): void
    {
        $tags = $this->normalize($tags);
        $hash = $this->hash($url);

        $this->connection()->transaction(function () use ($url, $hash, $tags): void {
            $this->query()->where('url_hash', $hash)->delete();

            foreach (array_chunk($tags, self::CHUNK) as $chunk) {
                $this->query()->insertOrIgnore(array_map(
                    fn (string $tag): array => ['url_hash' => $hash, 'url' => $url, 'tag' => $tag],
                    $chunk,
                ));
            }
        });
    }

    public function urlsFor(array $tags): array
    {
        if (($tags = $this->normalize($tags)) === []) {
            return [];
        }

        $urls = [];

        foreach (array_chunk($tags, self::CHUNK) as $chunk) {
            foreach ($this->query()->whereIn('tag', $chunk)->distinct()->pluck('url') as $url) {
                $urls[$url] = true;
            }
        }

        return array_keys($urls);
    }

    public function tagsFor(string $url): array
    {
        return $this->query()
            ->where('url_hash', $this->hash($url))
            ->orderBy('tag')
            ->pluck('tag')
            ->all();
    }

    public function forget(string $url): void
    {
        $this->query()->where('url_hash', $this->hash($url))->delete();
    }

    public function untracked(array $urls): array
    {
        if ($urls === []) {
            return [];
        }

        $tracked = [];

        foreach (array_chunk($urls, self::CHUNK) as $chunk) {
            $hashes = array_map(fn (string $url): string => $this->hash($url), $chunk);

            foreach ($this->query()->whereIn('url_hash', $hashes)->distinct()->pluck('url_hash') as $hash) {
                $tracked[$hash] = true;
            }
        }

        return array_values(array_filter(
            $urls,
            fn (string $url): bool => ! isset($tracked[$this->hash($url)]),
        ));
    }

    public function urls(): array
    {
        return $this->query()->distinct()->orderBy('url')->pluck('url')->all();
    }

    public function prune(array $keepUrls): int
    {
        $keep = [];

        foreach ($keepUrls as $url) {
            $keep[$this->hash($url)] = true;
        }

        // Worked out in PHP rather than as a NOT IN, because chunking a NOT IN
        // would make each chunk delete everything the other chunks kept.
        $stale = [];

        foreach ($this->query()->distinct()->pluck('url_hash') as $hash) {
            if (! isset($keep[$hash])) {
                $stale[] = $hash;
            }
        }

        if ($stale === []) {
            return 0;
        }

        $removed = 0;

        foreach (array_chunk($stale, self::CHUNK) as $chunk) {
            $removed += $this->query()->whereIn('url_hash', $chunk)->delete();
        }

        return $removed;
    }

    /**
     * A server-backed database reuses freed pages itself, so there is nothing
     * useful to do here. SQLite overrides this.
     */
    public function compact(): void {}

    public function flush(): void
    {
        $this->query()->delete();
    }

    public function stats(): array
    {
        return [
            'urls' => $this->query()->distinct()->count('url_hash'),
            'tags' => $this->query()->distinct()->count('tag'),
            'rows' => $this->query()->count(),
        ];
    }

    protected function query(): Builder
    {
        return $this->connection()->table($this->table());
    }

    protected function hash(string $url): string
    {
        return sha1($url);
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     */
    private function normalize(array $tags): array
    {
        return array_values(array_unique(array_map(
            static fn (string $tag): string => strlen($tag) > self::MAX_TAG_LENGTH ? 'sha1:'.sha1($tag) : $tag,
            array_filter($tags, static fn (string $tag): bool => $tag !== ''),
        )));
    }
}
