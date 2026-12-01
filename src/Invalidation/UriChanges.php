<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Invalidation;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;
use Statamic\Contracts\Entries\Entry;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Collection as Collections;
use Statamic\Structures\CollectionTree;
use Throwable;

/**
 * Works out which entries changed URL as a side effect of a save, so the pages
 * linking to them clear — and which origin an entry was re-pointed away from.
 *
 * A page that links to an entry records that entry's item tag, not the structure
 * that produced its URL (see InternalReads). Statamic rewrites dependent URLs
 * without dispatching a save for each of them, in two situations:
 *
 * - A tree save moves a branch. CollectionTree::diff() names every entry whose
 *   ancestry changed, descendants of a moved page included.
 * - A slug change on a page renames its descendants' URLs, and on a page that
 *   mounts a collection, the URL of every entry in it.
 *
 * Detecting a slug or origin change needs the values as they were stored, and by
 * the time the queued invalidation job runs neither driver still has them: the
 * Stache syncs an entry's original state while writing it, before EntrySaved,
 * and the Eloquent driver never keeps one. So they are compared on EntrySaving,
 * synchronously and before the write, and a change is noted in the cache for the
 * job to pick up. Nothing about the entry itself is touched — Statamic reads its
 * original state to decide whether to rewrite child URIs.
 */
final class UriChanges
{
    private const MARKER = 'cache-invalidation:entry-changed:';

    private const MARKER_TTL = 86400;

    public function __construct(
        private readonly Cache $cache,
    ) {}

    /**
     * Listener for EntrySaving.
     */
    public function rememberStoredState(EntrySaving $event): void
    {
        $entry = $event->entry;

        [$storedSlug, $storedOrigin] = $this->storedState($entry);

        if ($storedSlug === null && $storedOrigin === null) {
            return;
        }

        $slugChanged = $storedSlug !== null && $storedSlug !== $entry->slug();
        $previousOrigin = $storedOrigin !== null && $storedOrigin !== $this->originId($entry) ? $storedOrigin : null;

        if (! $slugChanged && $previousOrigin === null) {
            return;
        }

        // Merged, not overwritten: with a queue that runs behind, a rename and
        // then a re-point (or two re-points) can both land before the job does,
        // and it has to see every change since it last ran.
        $key = self::MARKER.$entry->id();
        $existing = $this->cache->get($key);

        $this->cache->put($key, [
            'slug' => $slugChanged || (bool) ($existing['slug'] ?? false),
            'origins' => array_values(array_unique(array_filter([
                ...(is_array($existing['origins'] ?? null) ? $existing['origins'] : []),
                $previousOrigin,
            ], 'is_string'))),
        ], self::MARKER_TTL);
    }

    /**
     * What this save changed, as noted on EntrySaving. Pulled: one save's
     * changes are read by that save's invalidation and nothing later, so a
     * worker handling the next save of the same entry starts clean.
     *
     * @return array{slug: bool, origins: list<string>} origins: what the entry pointed at before, when it was re-pointed
     */
    public function pull(Entry $entry): array
    {
        $marker = $this->cache->pull(self::MARKER.$entry->id());

        return [
            'slug' => (bool) ($marker['slug'] ?? false),
            'origins' => array_values(array_filter(is_array($marker['origins'] ?? null) ? $marker['origins'] : [], 'is_string')),
        ];
    }

    /**
     * The id of the entry's origin, read from the stored id rather than through
     * origin(), which would resolve the origin entry.
     */
    public function originId(Entry $entry): ?string
    {
        $origin = (fn () => $this->origin ?? null)->call($entry);

        if (is_object($origin) && method_exists($origin, 'id')) {
            $origin = $origin->id();
        }

        return is_string($origin) && $origin !== '' ? $origin : null;
    }

    /**
     * @param  array{slug: bool, origins: list<string>}  $changes  from pull()
     * @return list<string> ids of entries whose URL this entry's save changed
     */
    public function entriesMovedBy(Entry $entry, array $changes): array
    {
        if (! $changes['slug']) {
            return [];
        }

        try {
            $descendants = $this->descendantIds($entry);

            return array_values(array_unique([
                ...$descendants,
                ...$this->throughMounts([(string) $entry->id(), ...$descendants]),
            ]));
        } catch (Throwable $e) {
            Log::warning('Could not resolve the URLs moved by saving entry ['.$entry->id().']: '.$e->getMessage());

            return [];
        }
    }

    /**
     * @return list<string> ids of entries whose URL this tree save changed
     */
    public function entriesMovedByTree(CollectionTree $tree): array
    {
        try {
            // diff() reads the original tree without a guard, so a tree whose
            // original state was never synced is treated as moved wholesale.
            if ($tree->getOriginal('tree') === null) {
                $moved = $this->ids($tree->flattenedPages());
            } else {
                $diff = $tree->diff();
                $moved = array_map('strval', [...$diff->ancestryChanged(), ...$diff->added(), ...$diff->removed()]);
            }

            return array_values(array_unique([...$moved, ...$this->throughMounts($moved)]));
        } catch (Throwable $e) {
            Log::warning('Could not resolve the URLs moved by a ['.$tree->handle().'] tree save: '.$e->getMessage());

            return [];
        }
    }

    /**
     * Slug and origin as stored, before this save. The Stache keeps them in the
     * entry's original state until the write; the Eloquent driver only has them
     * on the model it loaded. A new entry has neither, and needs neither: it has
     * no descendants, mounts nothing and was never re-pointed.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function storedState(Entry $entry): array
    {
        if (method_exists($entry, 'getOriginal') && $entry->getOriginal() !== []) {
            return [$this->stringOrNull($entry->getOriginal('slug')), $this->stringOrNull($entry->getOriginal('origin'))];
        }

        if (! method_exists($entry, 'model')) {
            return [null, null];
        }

        try {
            $model = $entry->model();
        } catch (Throwable) {
            return [null, null];
        }

        if (! is_object($model) || ! ($model->exists ?? false)) {
            return [null, null];
        }

        return [$this->stringOrNull($model->getOriginal('slug')), $this->stringOrNull($model->getOriginal('origin_id'))];
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? (string) $value : null;
    }

    /**
     * @return list<string>
     */
    private function descendantIds(Entry $entry): array
    {
        $collection = $entry->collection();

        if (! $collection || ! $collection->hasStructure()) {
            return [];
        }

        $page = $collection->structure()->in($entry->locale())?->find($entry->id());

        return $page ? $this->ids($page->flattenedPages()) : [];
    }

    /**
     * Entries whose URL runs through one of the given pages because their
     * collection is mounted on it — recursively, since a mounted collection's
     * entries can carry mounts of their own.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function throughMounts(array $ids): array
    {
        $mounts = $this->mountMap();

        if ($mounts === []) {
            return [];
        }

        $found = [];
        $queue = $ids;
        $seen = array_fill_keys($ids, true);

        while (($id = array_shift($queue)) !== null) {
            foreach ($mounts[$id] ?? [] as $collection) {
                foreach ($collection->queryEntries()->pluck('id') as $entryId) {
                    $entryId = (string) $entryId;

                    if (! isset($seen[$entryId])) {
                        $seen[$entryId] = true;
                        $found[] = $entryId;
                        $queue[] = $entryId;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Mount entry id => the collections mounted on it. Read from each
     * collection's stored id rather than through mount(), which would resolve
     * the entry.
     *
     * @return array<string, list<\Statamic\Contracts\Entries\Collection>>
     */
    private function mountMap(): array
    {
        $map = [];

        foreach (Collections::all() as $collection) {
            $mount = (fn () => $this->mount ?? null)->call($collection);

            if (is_object($mount) && method_exists($mount, 'id')) {
                $mount = $mount->id();
            }

            if (is_string($mount) && $mount !== '') {
                $map[$mount][] = $collection;
            }
        }

        return $map;
    }

    /**
     * @param  iterable<mixed>  $pages
     * @return list<string>
     */
    private function ids(iterable $pages): array
    {
        $ids = [];

        // A collection tree's page carries the entry id as its reference; its own
        // id is a branch id.
        foreach ($pages as $page) {
            $id = is_object($page) && method_exists($page, 'reference') ? $page->reference() : null;

            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
