<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Invalidation;

use RoxDigital\CacheInvalidation\Support\Sites;
use RoxDigital\CacheInvalidation\Tag;
use Statamic\Contracts\Assets\Asset;
use Statamic\Contracts\Entries\Collection;
use Statamic\Contracts\Entries\Entry;
use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Globals\Variables;
use Statamic\Contracts\Structures\Nav;
use Statamic\Contracts\Structures\NavTree;
use Statamic\Structures\CollectionTree;
use Statamic\Taxonomies\LocalizedTerm;
use Statamic\Taxonomies\Term;
use Throwable;

/**
 * The mirror of the recorders: which tags a saved item invalidates.
 *
 * Every list tag is resolved both plain and, on a multisite install, scoped to
 * the sites the change can show up in. The plain form keeps unscoped reads and
 * graph rows recorded before scoping existed correct.
 */
final class TagResolver
{
    public function __construct(
        private readonly UriChanges $uriChanges,
    ) {}

    /**
     * @return list<string>
     */
    public function forItem(mixed $item): array
    {
        $tags = match (true) {
            $item instanceof Entry => $this->forEntry($item),

            $item instanceof LocalizedTerm, $item instanceof Term => $this->forTerm($item),

            $item instanceof Variables => Sites::resolved(
                Tag::globalSet((string) $item->globalSet()->handle()),
                $this->sitesInheritingVariables($item),
            ),

            $item instanceof Form => [Tag::form((string) $item->handle())],

            // A nav is tagged where it renders rather than clearing the whole
            // cache, so a nav used on a handful of pages clears only those. Its
            // config spans every site; a tree belongs to one.
            $item instanceof Nav => Sites::resolved(Tag::nav((string) $item->handle())),

            $item instanceof NavTree => Sites::resolved(
                Tag::nav((string) $item->structure()->handle()),
                [(string) $item->locale()],
            ),

            $item instanceof Collection => Sites::resolved(Tag::collection((string) $item->handle())),

            $item instanceof CollectionTree => $this->forCollectionTree($item),

            $item instanceof Asset => $this->forAsset($item),

            default => [],
        };

        return array_values(array_unique(array_filter($tags)));
    }

    /**
     * An entry yields its item tag and its collection's list tag; the list tag is
     * what makes a newly created entry appear on pages that have never seen it.
     *
     * Plus `origin:` for a localization, so pages that looked up "this entry in
     * that site" notice it appear, change or go — including under the origin it
     * had before, when it was re-pointed.
     *
     * Plus the URLs it moves: see UriChanges.
     *
     * @return list<string>
     */
    private function forEntry(Entry $entry): array
    {
        $tags = [Tag::entry((string) $entry->id())];

        if ($handle = $entry->collectionHandle()) {
            array_push($tags, ...Sites::resolved(Tag::collection((string) $handle), [(string) $entry->locale()]));
        }

        $changes = $this->uriChanges->pull($entry);

        foreach (array_unique(array_filter([$this->uriChanges->originId($entry), ...$changes['origins']])) as $origin) {
            $tags[] = Tag::origin($origin);
        }

        foreach ($this->uriChanges->entriesMovedBy($entry, $changes) as $id) {
            $tags[] = Tag::entry($id);
        }

        return $tags;
    }

    /**
     * By id, never by the localized slug: every localization shares the id and
     * inherits from the default locale, so a save in any locale reaches every
     * page showing the term. Taxonomy list tags are not narrowed to a site for
     * the same reason.
     *
     * @return list<string>
     */
    private function forTerm(LocalizedTerm|Term $term): array
    {
        $taxonomy = $term->taxonomyHandle();
        $id = $term->id();

        return array_values(array_unique(array_filter([
            is_string($id) && $id !== '' ? Tag::termId($id) : null,
            $taxonomy ? Tag::taxonomy((string) $taxonomy) : null,
            ...$this->localizedSlugTags($term),
        ])));
    }

    /**
     * Before 2.1 a term was recorded under the slug of the locale it rendered
     * in. Graph rows from then carry those tags until their pages re-render, so a
     * save resolves them too.
     *
     * @return list<string>
     */
    private function localizedSlugTags(LocalizedTerm|Term $term): array
    {
        try {
            $base = $term instanceof LocalizedTerm ? $term->term() : $term;
            $taxonomy = (string) $base->taxonomyHandle();

            return $base->taxonomy()->sites()
                ->map(fn ($site) => $base->in((string) $site)?->slug())
                ->filter(fn ($slug): bool => is_string($slug) && $slug !== '')
                ->map(fn (string $slug): string => Tag::term($taxonomy, $slug))
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * A tree save reorders a listing — the collection's list tag, in the tree's
     * site — and moves the URLs of every entry whose ancestry changed, which
     * pages linking to those entries carry only as item tags.
     *
     * @return list<string>
     */
    private function forCollectionTree(CollectionTree $tree): array
    {
        $tags = Sites::resolved(Tag::collection((string) $tree->collection()->handle()), [(string) $tree->locale()]);

        foreach ($this->uriChanges->entriesMovedByTree($tree) as $id) {
            $tags[] = Tag::entry($id);
        }

        return $tags;
    }

    /**
     * An asset's id is its path, so a move or rename saves it under an id no
     * page has recorded yet. The original path is what rendered pages carry.
     * Statamic rewrites references stored in entries, and those saves clear their
     * own pages, but not a path a template or global passes to the glide tag.
     *
     * Also the container's list tag, mirroring entries: a save can change where
     * an asset sorts or whether it matches a filter, and an upload is an asset no
     * page has seen yet.
     *
     * @return list<string>
     */
    private function forAsset(Asset $asset): array
    {
        $container = (string) $asset->container()->handle();

        // getOriginal() is on Statamic's concrete asset, not the contract.
        $original = method_exists($asset, 'getOriginal') ? $asset->getOriginal('path') : null;

        return [
            Tag::asset((string) $asset->id()),
            is_string($original) && $original !== '' ? Tag::asset("{$container}::{$original}") : null,
            Tag::assetContainer($container),
        ];
    }

    /**
     * The sites showing these variables: their own, and every site whose
     * variables fall back to them through the set's origin chain. Statamic only
     * dispatches the save for the edited site, so the inheriting ones have to be
     * reached from here.
     *
     * @return list<string>|null null when it cannot be worked out, meaning every site
     */
    private function sitesInheritingVariables(Variables $variables): ?array
    {
        try {
            $locale = (string) $variables->locale();
            $origins = $variables->globalSet()->origins()->all();
        } catch (Throwable) {
            return null;
        }

        $sites = [];

        foreach (array_keys($origins) as $site) {
            $cursor = (string) $site;
            $seen = [];

            while ($cursor !== '' && ! isset($seen[$cursor])) {
                if ($cursor === $locale) {
                    $sites[] = (string) $site;

                    break;
                }

                $seen[$cursor] = true;
                $cursor = (string) ($origins[$cursor] ?? '');
            }
        }

        return $sites === [] ? [$locale] : $sites;
    }
}
