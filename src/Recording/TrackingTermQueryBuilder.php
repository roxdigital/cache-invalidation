<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use Statamic\Stache\Query\TermQueryBuilder;
use Statamic\Stache\Stores\Store;

/**
 * The term equivalent of TrackingEntryQueryBuilder, for the Stache driver. Same
 * two hooks, same reasons; what is recorded is decided in RecordsTermReads.
 */
final class TrackingTermQueryBuilder extends TermQueryBuilder
{
    use AppliesInheritedScopes;
    use RecordsTermReads;

    public function __construct(
        Store $store,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($store);
    }

    protected function getFilteredKeys()
    {
        $this->recordTermScope();

        return parent::getFilteredKeys();
    }

    public function pluck($column, $key = null)
    {
        $this->recordTermScope(itemsFollow: false);

        return parent::pluck($column, $key);
    }

    public function count()
    {
        $this->recordTermScope(itemsFollow: false);

        return parent::count();
    }

    protected function getItems($keys)
    {
        $items = parent::getItems($keys);

        $this->recordTermItems($items);

        return $items;
    }

    protected function recorder(): DependencyRecorder
    {
        return $this->recorder;
    }

    protected function termWheres(): WhereClauses
    {
        return WhereClauses::of($this->wheres);
    }

    protected function termIdentifyingColumns(): array
    {
        return ['id', 'uri'];
    }

    protected function boundedTermIds(): ?array
    {
        $ids = $this->termWheres()->valuesOf('id');

        return $ids === null ? null : array_values(array_filter($ids, fn (string $id): bool => str_contains($id, '::')));
    }

    protected function queriedTaxonomies(): array
    {
        return array_values(array_filter((array) $this->taxonomies, 'is_string'));
    }
}
