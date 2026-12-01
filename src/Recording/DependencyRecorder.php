<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Tag;

/**
 * Accumulates the tags a single render depends on.
 *
 * Bound as a singleton, so in PHP-FPM its lifetime is the request. Long-running
 * processes (queue workers, Octane) must call reset() between units of work; the
 * service provider wires that up.
 *
 * Nothing here decides what is worth recording — the tracking query builders and
 * repositories do. This only collects, deduplicates and caps.
 */
final class DependencyRecorder
{
    /**
     * Beyond this, a page is recorded as depending on everything instead. An
     * overview listing thousands of entries would otherwise write thousands of
     * rows per render for no invalidation benefit: it already carries the
     * collection tag, which covers every one of them.
     */
    private const MAX_TAGS = 2000;

    /** @var array<string, true> */
    private array $tags = [];

    private bool $overflowed = false;

    /**
     * How many suppressed() calls are open. A depth rather than a flag so a
     * capture can tell suppression that started inside it from suppression it was
     * opened under.
     */
    private int $suppressDepth = 0;

    /**
     * Open captures, innermost last, each with the suppression depth it was
     * opened at.
     *
     * @var list<array{depth: int, tags: array<string, true>}>
     */
    private array $captures = [];

    /**
     * Ignore everything recorded while the callback runs.
     *
     * For Statamic's own resolution machinery, which queries content to work out
     * *which* entry a request is for, and for page furniture a site deliberately
     * represents by a single coarse tag. See TrackingEntryRepository and
     * CacheTags::withoutRecording().
     */
    public function suppressed(callable $callback): mixed
    {
        $this->suppressDepth++;

        try {
            return $callback();
        } finally {
            $this->suppressDepth--;
        }
    }

    /**
     * Run the callback and return what it produced together with every tag it
     * recorded.
     *
     * For fragment caches: a fragment served from cache reads nothing, so the tags
     * its first render recorded are stored next to it and replayed with add() on
     * every later hit. See FragmentCache.
     *
     * The captured set is what the fragment itself depends on, independent of
     * where it was first rendered. Tags the page already carried are included, and
     * a fragment first rendered inside withoutRecording() still captures its reads
     * — replaying them is then subject to whatever suppression is active at the
     * hit. Suppression that starts inside the fragment stays suppressed.
     *
     * @return array{0: mixed, 1: list<string>}
     */
    public function capture(callable $callback): array
    {
        $capture = $this->openCapture();

        try {
            $result = $callback();
        } finally {
            $captured = $this->closeCapture($capture);
        }

        return [$result, $captured];
    }

    /**
     * capture() for callers that cannot pass a callable — a Blade directive opens
     * in one PHP block and closes in another. Returns a handle for closeCapture().
     */
    public function openCapture(): int
    {
        $this->captures[] = ['depth' => $this->suppressDepth, 'tags' => []];

        return (int) array_key_last($this->captures);
    }

    /**
     * Close a capture and any opened inside it that were left open, and return
     * what it collected.
     *
     * @return list<string>
     */
    public function closeCapture(int $capture): array
    {
        if (! isset($this->captures[$capture])) {
            return [];
        }

        $captured = array_keys($this->captures[$capture]['tags']);

        array_splice($this->captures, $capture);

        return $captured;
    }

    public function add(string ...$tags): void
    {
        foreach ($tags as $tag) {
            if ($tag === '') {
                continue;
            }

            $this->captureTag($tag);

            if ($this->suppressDepth > 0 || $this->overflowed || isset($this->tags[$tag])) {
                continue;
            }

            if (count($this->tags) >= self::MAX_TAGS) {
                $this->overflow();

                continue;
            }

            $this->tags[$tag] = true;
        }
    }

    /**
     * @param  iterable<mixed>  $ids
     */
    public function entries(iterable $ids): void
    {
        foreach ($ids as $id) {
            if (is_string($id) && $id !== '') {
                $this->add(Tag::entry($id));
            }
        }
    }

    /**
     * @param  iterable<mixed>  $handles
     */
    public function collections(iterable $handles): void
    {
        foreach ($handles as $handle) {
            if (is_string($handle) && $handle !== '') {
                $this->add(Tag::collection($handle));
            }
        }
    }

    public function term(string $taxonomy, string $slug): void
    {
        $this->add(Tag::term($taxonomy, $slug));
    }

    /**
     * @param  iterable<mixed>  $ids  term ids, "{taxonomy}::{slug}"
     */
    public function terms(iterable $ids): void
    {
        foreach ($ids as $id) {
            if (is_string($id) && str_contains($id, '::')) {
                $this->add(Tag::termId($id));
            }
        }
    }

    /**
     * @param  iterable<mixed>  $handles
     */
    public function taxonomies(iterable $handles): void
    {
        foreach ($handles as $handle) {
            if (is_string($handle) && $handle !== '') {
                $this->add(Tag::taxonomy($handle));
            }
        }
    }

    public function globalSet(string $handle): void
    {
        $this->add(Tag::globalSet($handle));
    }

    public function form(string $handle): void
    {
        $this->add(Tag::form($handle));
    }

    public function nav(string $handle): void
    {
        $this->add(Tag::nav($handle));
    }

    /**
     * @param  iterable<mixed>  $ids
     */
    public function assets(iterable $ids): void
    {
        foreach ($ids as $id) {
            if (is_string($id) && $id !== '') {
                $this->add(Tag::asset($id));
            }
        }
    }

    public function assetContainer(string $handle): void
    {
        $this->add(Tag::assetContainer($handle));
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return array_keys($this->tags);
    }

    public function isEmpty(): bool
    {
        return $this->tags === [];
    }

    public function overflowed(): bool
    {
        return $this->overflowed;
    }

    public function suppressing(): bool
    {
        return $this->suppressDepth > 0;
    }

    public function reset(): void
    {
        $this->tags = [];
        $this->overflowed = false;
        $this->suppressDepth = 0;
        $this->captures = [];
    }

    private function captureTag(string $tag): void
    {
        foreach ($this->captures as $i => $capture) {
            if ($this->suppressDepth > $capture['depth']) {
                continue;
            }

            if (isset($capture['tags'][Tag::OVERFLOW]) || isset($capture['tags'][$tag])) {
                continue;
            }

            if (count($capture['tags']) >= self::MAX_TAGS) {
                $this->captures[$i]['tags'] = [Tag::OVERFLOW => true];

                continue;
            }

            $this->captures[$i]['tags'][$tag] = true;
        }
    }

    /**
     * Collapse to the overflow tag and stop collecting. Deliberately lossy in
     * the safe direction: the page is now cleared by any content save, which
     * beats a silently truncated tag set that would leave it stale.
     */
    private function overflow(): void
    {
        $this->tags = [Tag::OVERFLOW => true];
        $this->overflowed = true;
    }
}
