<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Contracts\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Stache\Stache;

/**
 * Repository-level recording shared by the Stache and Eloquent entry
 * repositories.
 *
 * findByUri() separates "which entry is this request for" from "what does this
 * page display". For a structured collection it consults the collection tree,
 * whose validation reads the whole collection; suppressing the call and then
 * recording the entry it returned keeps the dependency that is real and drops
 * the bookkeeping that is not.
 *
 * find() and whereInId() record what they return directly, not only through the
 * query builder: the Eloquent repository memoises lookups in Blink, so a lookup
 * first made while recording was suppressed (resolving the URL, building a nav)
 * would otherwise be served from memory later in the render and recorded by
 * nobody. Recording twice is free.
 */
trait TracksEntryLookups
{
    public function __construct(
        Stache $stache,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($stache);
    }

    public function find($id): ?Entry
    {
        $entry = parent::find($id);

        if ($entry !== null) {
            $this->recorder->entries([$entry->id()]);
        }

        return $entry;
    }

    public function whereInId($ids): EntryCollection
    {
        $entries = parent::whereInId($ids);

        $this->recorder->entries($entries->map->id());

        return $entries;
    }

    public function findByUri(string $uri, ?string $site = null): ?Entry
    {
        $entry = $this->recorder->suppressed(fn (): ?Entry => parent::findByUri($uri, $site));

        if ($entry !== null) {
            $this->recorder->entries([$entry->id()]);
        }

        return $entry;
    }
}
