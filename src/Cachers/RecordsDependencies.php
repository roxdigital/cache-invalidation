<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Cachers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RoxDigital\CacheInvalidation\Events\PageDependenciesRecorded;
use Statamic\Facades\Blink;
use Statamic\Facades\Site;
use RoxDigital\CacheInvalidation\Graph\DependencyGraph;
use RoxDigital\CacheInvalidation\Recording\DependencyRecorder;
use RoxDigital\CacheInvalidation\Support\Coverage;
use RoxDigital\CacheInvalidation\Tag;
use Throwable;

/**
 * Writes the graph row at the moment a page enters the static cache.
 *
 * cachePage() is the only place that knows both the canonical URL and that the
 * page is actually being cached, and it is reached identically by the file and
 * application drivers — which is why this hooks the concrete cachers by subclass
 * rather than decorating the Cacher binding. Statamic's cache middleware
 * branches on `instanceof ApplicationCacher`, `FileCacher` and `NullCacher`; a
 * decorator would silently change which status codes get cached.
 */
trait RecordsDependencies
{
    public function cachePage(Request $request, $content)
    {
        parent::cachePage($request, $content);

        $url = $this->getUrl($request);

        // Mirrors the parent's own early return. An excluded URL is never
        // cached, so it must not gain a graph row either.
        if ($this->isExcluded($url)) {
            return;
        }

        // Deliberately no reset() here. While handling an error the middleware
        // caches the shared error URL and then the real URL within one request,
        // and both rows need the full tag set.
        $tags = app(DependencyRecorder::class)->tags();

        // With `share_errors` an error served from the shared copy is cached under
        // its real URL without a render, so the recorder only saw the lookup that
        // resolved the URL. Without the shared page's dependencies (navigation,
        // globals) that copy would stay stale after they are saved.
        if (Blink::get('static-cache.shared-error')) {
            $tags = array_values(array_unique([...$tags, ...$this->sharedErrorTags($request, $content)]));
        }

        // A repository the addon could not substitute records nothing, so this
        // page may have dependencies nobody saw. Depend on everything instead;
        // `doctor` names the gap. See Coverage.
        if (! app(Coverage::class)->complete()) {
            $tags[] = Tag::OVERFLOW;
        }

        try {
            app(DependencyGraph::class)->record($url, $tags);

            PageDependenciesRecorded::dispatch($url, $tags);
        } catch (Throwable $e) {
            // Recording is best effort: a visitor's page render must not fail
            // because the graph could not be written, or because a listener of
            // PageDependenciesRecorded threw. A missing row leaves the
            // URL untracked, which the safety net clears on the next save, so
            // the failure mode is over-invalidation rather than stale content.
            Log::warning('Could not record cache dependencies for ['.$url.']: '.$e->getMessage());
        }
    }

    /**
     * The dependencies recorded for the shared error page this response was
     * copied from.
     *
     * @return list<string>
     */
    private function sharedErrorTags(Request $request, $content): array
    {
        $path = '/__shared-errors/'.Site::current()->handle().'/'.$content->getStatusCode();

        $shared = Request::create($request->getSchemeAndHttpHost().$path);

        return app(DependencyGraph::class)->tagsFor($this->getUrl($shared));
    }
}
