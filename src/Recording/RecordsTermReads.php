<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use Statamic\Facades\Taxonomy;

/**
 * The term counterpart of RecordsEntryReads, shared by the Stache and Eloquent
 * term builders.
 *
 * Taxonomy list tags are deliberately never narrowed to a site. A localized term
 * inherits its values from the default locale, and Statamic only dispatches the
 * save for the locale that was edited, so a listing in any site can change when a
 * term is saved in another.
 */
trait RecordsTermReads
{
    abstract protected function recorder(): DependencyRecorder;

    abstract protected function termWheres(): WhereClauses;

    /**
     * @return list<string>
     */
    abstract protected function termIdentifyingColumns(): array;

    /**
     * @return list<string> the taxonomies the query is limited to, [] for all
     */
    abstract protected function queriedTaxonomies(): array;

    /**
     * The term ids a bounded query is pinned to, or null when they cannot be
     * worked out from its clauses.
     *
     * @return list<string>|null
     */
    abstract protected function boundedTermIds(): ?array;

    /**
     * @param  bool  $itemsFollow  false for terminals that read without hydrating
     *                             terms; a pinned query then records the ids it
     *                             asked for. See RecordsEntryReads.
     */
    protected function recordTermScope(bool $itemsFollow = true): void
    {
        if ($this->termWheres()->boundedBy($this->termIdentifyingColumns())) {
            if ($itemsFollow) {
                return;
            }

            if (($ids = $this->boundedTermIds()) !== null) {
                $this->recorder()->terms($ids);

                return;
            }
        }

        $this->recorder()->taxonomies($this->queriedTaxonomies() ?: Taxonomy::handles()->all());
    }

    /**
     * @param  iterable<mixed>  $terms
     */
    protected function recordTermItems(iterable $terms): void
    {
        $ids = [];

        foreach ($terms as $term) {
            if (is_object($term) && method_exists($term, 'id')) {
                $ids[] = $term->id();
            }
        }

        $this->recorder()->terms($ids);
    }
}
