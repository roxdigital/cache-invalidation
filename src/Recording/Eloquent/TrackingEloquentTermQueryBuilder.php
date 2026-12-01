<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use RoxDigital\CacheInvalidation\Recording\AppliesInheritedScopes;
use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use RoxDigital\CacheInvalidation\Recording\Query\WhereClauses;
use RoxDigital\CacheInvalidation\Recording\RecordsTermReads;
use Statamic\Eloquent\Taxonomies\TermQueryBuilder;

/**
 * The statamic/eloquent-driver counterpart of TrackingTermQueryBuilder. Hooks the
 * same terminals as TrackingEloquentEntryQueryBuilder.
 *
 * The driver rewrites where('id', 'topics::news') into a taxonomy filter plus a
 * `slug` clause, so `slug` within a known taxonomy is what identifies a term here.
 */
class TrackingEloquentTermQueryBuilder extends TermQueryBuilder
{
    use AppliesInheritedScopes;
    use RecordsTermReads;

    public function __construct(
        Builder $builder,
        private readonly DependencyRecorder $recorder,
    ) {
        parent::__construct($builder);
    }

    public function get($columns = ['*'])
    {
        $this->recordTermScope();

        return parent::get($columns);
    }

    public function paginate($perPage = null, $columns = [], $pageName = 'page', $page = null)
    {
        $this->recordTermScope();

        return parent::paginate($perPage, $columns, $pageName, $page);
    }

    public function count()
    {
        $this->recordTermScope(itemsFollow: false);

        return parent::count();
    }

    public function exists()
    {
        $this->recordTermScope(itemsFollow: false);

        return parent::exists();
    }

    public function getCountForPagination()
    {
        $this->recordTermScope(itemsFollow: false);

        return parent::getCountForPagination();
    }

    public function find($id, $columns = ['*'])
    {
        $term = parent::find($id, $columns);

        if ($term !== null) {
            $this->recordTermItems([$term]);
        }

        return $term;
    }

    /**
     * A call that hands back the builder is still composing the query; anything
     * else has read from the database, so the scope is recorded.
     */
    public function __call($method, $args)
    {
        $result = parent::__call($method, $args);

        if ($result !== $this) {
            $this->recordTermScope(itemsFollow: false);
        }

        return $result;
    }

    protected function transform($items, $columns = [])
    {
        $terms = parent::transform($items, $columns);

        $this->recordTermItems($terms);

        return $terms;
    }

    protected function recorder(): DependencyRecorder
    {
        return $this->recorder;
    }

    protected function termWheres(): WhereClauses
    {
        return WhereClauses::of($this->builder->getQuery()->wheres);
    }

    /**
     * A slug identifies a term only within a taxonomy. The driver moves the
     * taxonomy of an id lookup ("topics::news") into $taxonomies, so an id query
     * is always bounded; a bare where('slug', 'php') across every taxonomy is
     * not, since a term with that slug can be created in any of them.
     */
    protected function termIdentifyingColumns(): array
    {
        return $this->queriedTaxonomies() === [] ? ['id'] : ['id', 'slug'];
    }

    protected function boundedTermIds(): ?array
    {
        $slugs = $this->termWheres()->valuesOf('slug');
        $taxonomies = $this->queriedTaxonomies();

        if ($slugs === null || $taxonomies === []) {
            return null;
        }

        $ids = [];

        foreach ($taxonomies as $taxonomy) {
            foreach ($slugs as $slug) {
                $ids[] = $taxonomy.'::'.$slug;
            }
        }

        return $ids;
    }

    protected function queriedTaxonomies(): array
    {
        return array_values(array_filter((array) $this->taxonomies, 'is_string'));
    }
}
