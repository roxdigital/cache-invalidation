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
     * What a page depends on, from a full URL or a path.
     *
     * A path is tried against every origin the site is served from, because a
     * cached page is keyed on its absolute URL and an editor types what they see
     * in the address bar, not the host. The first candidate the graph knows wins;
     * failing that, the first that is cached; failing that, the first.
     *
     * @return array{url: string, cached: bool, tags: list<string>}
     */
    public function page(string $input): array
    {
        $cached = $this->cached->all();
        $first = null;
        $found = null;

        foreach ($this->candidates($input) as $candidate) {
            // Statamic keys the cache on the normalised request URL, which may or
            // may not carry a trailing slash depending on the site. Try both
            // rather than reporting "not found" for a URL that is plainly cached.
            foreach ([$candidate, $this->otherSlash($candidate)] as $url) {
                $tags = $this->graph->tagsFor($url);
                $isCached = in_array($url, $cached, true);

                $first ??= ['url' => $url, 'cached' => $isCached, 'tags' => $tags];

                if ($tags !== []) {
                    return ['url' => $url, 'cached' => $isCached, 'tags' => $tags];
                }

                if ($isCached) {
                    $found ??= ['url' => $url, 'cached' => true, 'tags' => []];
                }
            }
        }

        return $found ?? $first ?? ['url' => $input, 'cached' => false, 'tags' => []];
    }

    /**
     * Whether the input names a page rather than a piece of content.
     */
    public static function looksLikePage(string $input): bool
    {
        return (bool) preg_match('#^(https?:)?//#i', $input) || str_starts_with($input, '/');
    }

    /**
     * @return list<string>
     */
    private function candidates(string $input): array
    {
        $input = trim($input);

        if (preg_match('#^https?://#i', $input)) {
            return [$input];
        }

        if (str_starts_with($input, '//')) {
            return ['https:'.$input, 'http:'.$input];
        }

        $path = '/'.ltrim($input, '/');

        return array_map(fn (string $origin): string => $origin.$path, $this->origins());
    }

    /**
     * @return list<string>
     */
    private function origins(): array
    {
        $urls = [...$this->cached->domains(), (string) config('app.url')];

        foreach (Site::all() as $site) {
            $urls[] = (string) $site->absoluteUrl();
        }

        $origins = [];

        foreach ($urls as $url) {
            $parts = parse_url($url);

            if (isset($parts['scheme'], $parts['host'])) {
                $origins[$parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')] = true;
            }
        }

        return array_keys($origins);
    }

    private function otherSlash(string $url): string
    {
        return str_ends_with($url, '/') ? rtrim($url, '/') : $url.'/';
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
