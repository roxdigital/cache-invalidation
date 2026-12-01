<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use RoxDigital\CacheInvalidation\Support\Sites;
use RoxDigital\CacheInvalidation\Tag;
use Statamic\Facades\Collection;

/**
 * What an entry query depends on, shared by the Stache and Eloquent builders so
 * both drivers record exactly the same tags for the same query.
 *
 * Three outcomes, from narrowest to broadest:
 *
 * - Bounded by id or uri: only the entries returned matter. Nothing beyond the
 *   item tags is recorded.
 * - Bounded by origin: the query asks for the localizations of known entries,
 *   which is what `Entry::in($site)` and the entries fieldtype do on every
 *   non-default site. Recorded as `origin:{id}`, which a localization's save
 *   resolves, instead of the whole collection.
 * - Anything else can return an entry created later, so it records the list tag
 *   of every collection it spans — narrowed to the queried sites on a multisite
 *   install.
 *
 * Reads made while Statamic validates a structure tree are skipped entirely; see
 * InternalReads.
 *
 * `uri` counts as identifying even though, strictly, a newly created entry could
 * claim an existing URI. Statamic resolves every frontend request through
 * findByUri(), which queries `uri` with no collection scope, so treating it as a
 * set query made every rendered page depend on every collection. The case given
 * up is narrow: an entry that takes over a URI has that URL in its own
 * absoluteUrl(), which Statamic invalidates directly.
 */
trait RecordsEntryReads
{
    abstract protected function recorder(): DependencyRecorder;

    abstract protected function entryWheres(): WhereClauses;

    /**
     * @return list<string> the collections the query is limited to, [] for all
     */
    abstract protected function queriedCollections(): array;

    /**
     * @param  bool  $itemsFollow  false for terminals that read values without
     *                             hydrating entries — pluck(), Eloquent pass-throughs.
     *                             Nothing records item tags for those, so a query
     *                             pinned to ids records the ids it asked for (a
     *                             superset of what it got, which is safe), and one
     *                             pinned to uris falls back to the list scope.
     */
    protected function recordEntryScope(bool $itemsFollow = true): void
    {
        $wheres = $this->entryWheres();

        if ($itemsFollow && $wheres->boundedBy(['id', 'uri'])) {
            return;
        }

        if (! $itemsFollow && $wheres->boundedBy(['id']) && ($ids = $wheres->valuesOf('id')) !== null) {
            $this->recorder()->entries($ids);

            return;
        }

        if (($origins = $wheres->valuesOf('origin')) !== null) {
            foreach ($origins as $origin) {
                $this->recorder()->add(Tag::origin($origin));
            }

            return;
        }

        if (InternalReads::isTreeValidation()) {
            return;
        }

        $sites = $wheres->valuesOf('site');

        foreach ($this->queriedCollections() ?: Collection::handles()->all() as $handle) {
            if (is_string($handle) && $handle !== '') {
                $this->recorder()->add(...Sites::recorded(Tag::collection($handle), $sites));
            }
        }
    }

    /**
     * @param  iterable<mixed>  $entries
     */
    protected function recordEntryItems(iterable $entries): void
    {
        $ids = [];

        foreach ($entries as $entry) {
            if (is_object($entry) && method_exists($entry, 'id')) {
                $ids[] = $entry->id();
            }
        }

        $this->recorder()->entries($ids);
    }
}
