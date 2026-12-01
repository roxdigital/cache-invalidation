<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use Statamic\Stache\Query\EntryQueryBuilder;
use Statamic\Stache\Stores\Store;

/**
 * Records which entries and collections a render read, for the Stache driver.
 *
 * The two overrides are chosen for where the base class dispatches, not for
 * where the API reads best:
 *
 * - getFilteredKeys() is reached by every read path, including count() and
 *   pluck(), which bypass get() entirely in Stache\Query\Builder. Overriding
 *   get() alone would silently miss them.
 * - getItems() is reached only by get(), and only with keys that have already
 *   had limit and offset applied — so item tags describe what was rendered
 *   rather than everything that matched.
 *
 * What gets recorded is decided in RecordsEntryReads, shared with the Eloquent
 * driver's builder.
 */
final class TrackingEntryQueryBuilder extends EntryQueryBuilder
{
    use AppliesInheritedScopes;
    use RecordsEntryReads;

    public function __construct(
        Store $store,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($store);
    }

    protected function getFilteredKeys()
    {
        $this->recordEntryScope();

        return parent::getFilteredKeys();
    }

    /**
     * Reads values straight from the store's indexes, skipping getItems(), so the
     * entries it read are recorded from the query instead.
     */
    public function pluck($column, $key = null)
    {
        $this->recordEntryScope(itemsFollow: false);

        return parent::pluck($column, $key);
    }

    /**
     * Counts keys without building entries; exists() and pagination totals go
     * through here too.
     */
    public function count()
    {
        $this->recordEntryScope(itemsFollow: false);

        return parent::count();
    }

    protected function getItems($keys)
    {
        $items = parent::getItems($keys);

        $this->recordEntryItems($items);

        return $items;
    }

    protected function recorder(): DependencyRecorder
    {
        return $this->recorder;
    }

    protected function entryWheres(): WhereClauses
    {
        return WhereClauses::of($this->wheres);
    }

    /**
     * where('collection', ...) never lands in $wheres — EntryQueryBuilder
     * intercepts it into $collections first.
     */
    protected function queriedCollections(): array
    {
        return array_values(array_filter((array) $this->collections, 'is_string'));
    }
}
