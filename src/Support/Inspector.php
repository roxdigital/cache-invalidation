<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Support;

use RoxDigital\CacheInvalidation\CachedUrls;
use RoxDigital\CacheInvalidation\Graph\DependencyGraph;
use RoxDigital\CacheInvalidation\Invalidation\TagResolver;
use RoxDigital\CacheInvalidation\Tag;
use Statamic\Facades\Asset;
use Statamic\Facades\Entry;
use Statamic\Facades\Form;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Facades\Term;

/**
 * The two questions the graph can answer, asked from outside a save:
 *
 *  - what does this page depend on?
 *  - what would clear if I saved this?
 *
 * Shared by the console commands and the Control Panel so they cannot disagree.
 */
final class Inspector
{
    public function __construct(
        private readonly DependencyGraph $graph,
        private readonly CachedUrls $cached,
        private readonly TagResolver $resolver,
    ) {}

    /**
     * @return array{url: string, cached: bool, tags: list<string>}
     */
    public function page(string $url): array
    {
        // Statamic keys the cache on the normalised request URL, which may or may
        // not carry a trailing slash depending on the site. Try both rather than
        // reporting "not found" for a URL that is plainly cached.
        $variant = str_ends_with($url, '/') ? rtrim($url, '/') : $url.'/';

        $tags = $this->graph->tagsFor($url);

        if ($tags === [] && $variant !== '') {
            $tags = $this->graph->tagsFor($variant);
        }

        $cached = $this->cached->all();

        return [
            'url' => $url,
            'cached' => in_array($url, $cached, true) || in_array($variant, $cached, true),
            'tags' => $tags,
        ];
    }

    /**
     * @return array{label: string, tags: list<string>, urls: list<string>, untracked: list<string>}|null
     *         Null when the argument is not something that can be resolved to tags.
     */
    public function item(string $item): ?array
    {
        [$label, $tags] = $this->resolve($item);

        if ($tags === []) {
            return null;
        }

        return [
            'label' => $label,
            'tags' => $tags,
            'urls' => $this->graph->urlsFor([...$tags, Tag::OVERFLOW]),
            'untracked' => $this->graph->untracked($this->cached->all()),
        ];
    }

    /**
     * Tags grouped by what they name — `entry`, `global`, `collection` — in a
     * stable order, for showing a page's dependencies.
     *
     * @param  list<string>  $tags
     * @return array<string, list<string>>
     */
    public static function group(array $tags): array
    {
        $grouped = [];

        foreach ($tags as $tag) {
            $grouped[str_contains($tag, ':') ? strtok($tag, ':') : 'other'][] = $tag;
        }

        ksort($grouped);

        return $grouped;
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function resolve(string $item): array
    {
        if ($entry = Entry::find($item)) {
            return ["entry: {$entry->collectionHandle()}/{$entry->slug()}", $this->resolver->forItem($entry)];
        }

        if ($term = Term::find($item)) {
            return ["term: {$term->taxonomyHandle()}/{$term->slug()}", $this->resolver->forItem($term)];
        }

        // Asset ids share the "{handle}::{rest}" shape with term ids, so this comes
        // after terms. Guarded on the separator: without it Asset::find() treats
        // the argument as a URL and starts resolving containers.
        if (str_contains($item, '::') && ($asset = Asset::find($item))) {
            return ["asset: {$asset->id()}", $this->resolver->forItem($asset)];
        }

        if ($set = GlobalSet::find($item)) {
            $variables = $set->in(Site::default()->handle());

            return ["global: {$item}", $variables ? $this->resolver->forItem($variables) : [Tag::globalSet($item)]];
        }

        if ($form = Form::find($item)) {
            return ["form: {$item}", $this->resolver->forItem($form)];
        }

        // Anything namespaced like a tag is taken at face value, so a dependency
        // can be checked without owning an object to pass in.
        if (str_contains($item, ':')) {
            return ["tag: {$item}", [$item]];
        }

        return ['', []];
    }
}
