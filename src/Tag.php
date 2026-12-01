<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation;

/**
 * The tag vocabulary shared by the recorders and the invalidator.
 *
 * Two kinds of tag exist for anything that can be queried:
 *
 * - An item tag ("entry:{id}") means a page rendered that specific item. Only a
 *   change to that item affects the page.
 * - A list tag ("collection:{handle}") means a page ran a query whose result set
 *   can change when an item is *created*, so it must also react to saves of
 *   items it has never seen.
 *
 * Recording the list tag only for queries that are not pure id lookups is what
 * keeps invalidation targeted without letting a new entry go unnoticed.
 */
final class Tag
{
    /**
     * A page whose dependencies exceeded the recorder's cap. Treated as
     * "depends on everything": the invalidator always includes it, so such a
     * page is cleared by any content save.
     */
    public const OVERFLOW = '*';

    public static function entry(string $id): string
    {
        return 'entry:'.$id;
    }

    /**
     * The localizations of an entry: a page that looked up "the {site} version
     * of this entry" rather than an entry by id. Creating, deleting or
     * re-pointing a localization is what changes that answer, so it is the
     * localization's save that resolves this tag, not the origin's.
     */
    public static function origin(string $id): string
    {
        return 'origin:'.$id;
    }

    public static function collection(string $handle): string
    {
        return 'collection:'.$handle;
    }

    public static function term(string $taxonomy, string $slug): string
    {
        return self::termId($taxonomy.'::'.$slug);
    }

    /**
     * Keyed on the term id, "{taxonomy}::{default-locale slug}", which every
     * localization of a term shares. Never the localized slug: a localization
     * renders values it inherits from the default locale, so a save in any
     * locale has to reach pages in every locale that show the term.
     */
    public static function termId(string $id): string
    {
        return 'term:'.$id;
    }

    public static function taxonomy(string $handle): string
    {
        return 'taxonomy:'.$handle;
    }

    public static function globalSet(string $handle): string
    {
        return 'global:'.$handle;
    }

    public static function form(string $handle): string
    {
        return 'form:'.$handle;
    }

    public static function nav(string $handle): string
    {
        return 'nav:'.$handle;
    }

    /**
     * Keyed on the asset id, "{container}::{path}", which is also what Bard and
     * the asset fieldtype store. A move or rename changes it; the invalidator
     * covers that by resolving the original path as well.
     */
    public static function asset(string $id): string
    {
        return 'asset:'.$id;
    }

    /**
     * The list tag for assets: a page that queried a container for whatever it
     * holds rather than for specific paths.
     */
    public static function assetContainer(string $handle): string
    {
        return 'asset-container:'.$handle;
    }

    /**
     * Narrows a list tag to one site: "collection:articles@en" is a listing that
     * can only ever show English articles, so a Dutch save need not clear it.
     *
     * Only ever applied on a multisite install. On a single site the scoped and
     * unscoped tag describe the same set, and keeping the unscoped form leaves
     * graphs recorded before scoping existed valid.
     */
    public static function inSite(string $tag, string $site): string
    {
        return $tag.'@'.$site;
    }
}
