<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Support;

use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Form;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Nav;
use Statamic\Facades\Site;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Throwable;

/**
 * Puts a name and a Control Panel link to a tag, so a page's dependencies read
 * as "Audit & Assurance" rather than `entry:0a04d053-…`.
 *
 * Only for showing a page's dependencies. Nothing here is on the invalidation
 * path, so a tag that cannot be resolved — content deleted since the page was
 * cached, say — simply stays as the raw tag.
 */
final class Relations
{
    /**
     * @param  list<string>  $tags
     * @return array<string, array{label: string, hint: ?string, url: ?string}>  Keyed by tag; only tags that resolved.
     */
    public function describe(array $tags): array
    {
        $entries = $this->entries($tags);
        $described = [];

        foreach ($tags as $tag) {
            try {
                $found = $this->one($tag, $entries);
            } catch (Throwable) {
                $found = null;
            }

            if ($found !== null) {
                $described[$tag] = $found;
            }
        }

        return $described;
    }

    /**
     * One query for every entry id, rather than one lookup per row.
     *
     * @param  list<string>  $tags
     * @return array<string, \Statamic\Contracts\Entries\Entry>
     */
    private function entries(array $tags): array
    {
        $ids = [];

        foreach ($tags as $tag) {
            if (str_starts_with($tag, 'entry:') || str_starts_with($tag, 'origin:')) {
                $ids[] = substr($tag, strpos($tag, ':') + 1);
            }
        }

        if ($ids === []) {
            return [];
        }

        try {
            return Entry::query()->whereIn('id', array_values(array_unique($ids)))->get()->keyBy(fn ($entry) => $entry->id())->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, \Statamic\Contracts\Entries\Entry>  $entries
     * @return array{label: string, hint: ?string, url: ?string}|null
     */
    private function one(string $tag, array $entries): ?array
    {
        if (! str_contains($tag, ':')) {
            return null;
        }

        [$kind, $rest] = explode(':', $tag, 2);

        // "@en" narrows a list tag to a site; the name belongs to what it narrows.
        [$name, $site] = str_contains($rest, '@') && ! in_array($kind, ['entry', 'origin', 'term', 'asset'], true)
            ? explode('@', $rest, 2)
            : [$rest, null];

        $siteName = $site !== null ? Site::get($site)?->name() : null;

        return match ($kind) {
            'entry', 'origin' => $this->entry($entries[$name] ?? null),

            'collection' => ($c = Collection::findByHandle($name))
                ? $this->row((string) $c->title(), $siteName, $c->showUrl())
                : null,

            'taxonomy' => ($t = Taxonomy::findByHandle($name))
                ? $this->row((string) $t->title(), $siteName, $t->showUrl())
                : null,

            'term' => ($t = Term::find($name))
                ? $this->row((string) ($t->get('title') ?? $t->slug()), (string) $t->taxonomy()->title(), $t->editUrl())
                : null,

            'global' => ($g = GlobalSet::findByHandle($name))
                ? $this->row((string) $g->title(), $siteName, $g->editUrl())
                : null,

            'nav' => ($n = Nav::findByHandle($name))
                ? $this->row((string) $n->title(), $siteName, $n->showUrl())
                : null,

            'form' => ($f = Form::find($name))
                ? $this->row((string) $f->title(), null, $f->editUrl())
                : null,

            'asset' => ($a = Asset::find($name))
                ? $this->row((string) $a->basename(), (string) $a->container()->title(), $a->editUrl())
                : null,

            'asset-container' => ($c = AssetContainer::find($name))
                ? $this->row((string) $c->title(), null, $c->showUrl())
                : null,

            default => null,
        };
    }

    /**
     * @return array{label: string, hint: ?string, url: ?string}|null
     */
    private function entry(?object $entry): ?array
    {
        if ($entry === null) {
            return null;
        }

        $title = (string) ($entry->get('title') ?: $entry->slug());
        $hint = (string) $entry->collection()->title();

        if (Site::multiEnabled()) {
            $hint .= ' · '.$entry->site()->name();
        }

        return $this->row($title, $hint, $entry->editUrl());
    }

    /**
     * @return array{label: string, hint: ?string, url: ?string}
     */
    private function row(string $label, ?string $hint, ?string $url): array
    {
        return ['label' => $label, 'hint' => $hint !== '' ? $hint : null, 'url' => $url];
    }
}
