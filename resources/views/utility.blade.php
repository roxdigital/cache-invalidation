@php
    $limit = $data['limit'];
    $result = $data['result'];
    $stats = $data['stats'];
@endphp

<style>
    .ci { display: flex; flex-direction: column; gap: 1.5rem; }
    .ci h2 { font-weight: 600; font-size: 1rem; margin: 0 0 .75rem; }
    .ci-card { border: 1px solid rgb(0 0 0 / .1); border-radius: .5rem; padding: 1rem 1.25rem; background: rgb(255 255 255 / .6); }
    .ci-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: 1rem; }
    .ci-stat dt { font-size: .75rem; opacity: .65; }
    .ci-stat dd { margin: 0; font-size: 1.5rem; font-weight: 600; }
    .ci-form { display: flex; gap: .5rem; }
    .ci-form input[type=text] { flex: 1; padding: .5rem .75rem; border: 1px solid rgb(0 0 0 / .2); border-radius: .375rem; font: inherit; }
    .ci-form button { padding: .5rem 1rem; border-radius: .375rem; border: 1px solid rgb(0 0 0 / .2); font: inherit; cursor: pointer; }
    .ci-muted { opacity: .65; font-size: .875rem; }
    .ci-warn { border-color: rgb(217 119 6 / .5); background: rgb(251 191 36 / .12); }
    .ci-list { margin: .5rem 0 0; padding: 0; list-style: none; font-family: ui-monospace, monospace; font-size: .8125rem; line-height: 1.6; word-break: break-all; }
    .ci h3 { font-size: .8125rem; font-weight: 600; margin: 1rem 0 .25rem; }
</style>

<div class="ci">
    @if ($data['error'])
        <div class="ci-card ci-warn">
            <strong>The dependency graph could not be read.</strong>
            <div class="ci-muted">{{ $data['error'] }}</div>
            <div class="ci-muted">Run <code>php artisan cache-invalidation:doctor</code> for a diagnosis.</div>
        </div>
    @else
        <div class="ci-card">
            <dl class="ci-stats">
                <div class="ci-stat"><dt>{{ __('Graph driver') }}</dt><dd>{{ $data['driver'] }}</dd></div>
                <div class="ci-stat"><dt>{{ __('Cached pages') }}</dt><dd>{{ number_format($stats['cached']) }}</dd></div>
                <div class="ci-stat"><dt>{{ __('With recorded dependencies') }}</dt><dd>{{ number_format($stats['tracked']) }}</dd></div>
                <div class="ci-stat"><dt>{{ __('Distinct dependencies') }}</dt><dd>{{ number_format($stats['tags']) }}</dd></div>
                <div class="ci-stat"><dt>{{ __('Per page (avg)') }}</dt><dd>{{ $stats['perPage'] }}</dd></div>
            </dl>

            @if ($stats['untracked'] > 0)
                <p class="ci-muted" style="margin: 1rem 0 0">
                    {{ trans_choice(':count cached page has|:count cached pages have', $stats['untracked']) }}
                    no recorded dependencies. Any save clears {{ $stats['untracked'] === 1 ? 'it' : 'them' }} until
                    {{ $stats['untracked'] === 1 ? 'it is' : 'they are' }} rendered again.
                </p>
            @endif
        </div>
    @endif

    <div class="ci-card">
        <h2>{{ __('What does this clear, or what does this page depend on?') }}</h2>

        <form method="get" class="ci-form">
            <input type="text" name="q" value="{{ $data['query'] }}" autocomplete="off"
                   placeholder="{{ __('An entry id, a page URL, a global handle, a tag like collection:articles…') }}">
            <button type="submit">{{ __('Look up') }}</button>
        </form>

        @if ($result && $result['type'] === 'unknown')
            <p class="ci-muted" style="margin: 1rem 0 0">
                {{ __('Could not resolve that to an entry, term, asset, global set, form, tag or page URL.') }}
            </p>
        @endif

        @if ($result && $result['type'] === 'item')
            <h3>{{ $result['label'] }}</h3>
            <p class="ci-muted" style="margin: 0">{{ implode(' ', $result['tags']) }}</p>

            <h3>
                {{ trans_choice('Saving it clears :count page|Saving it clears :count pages', count($result['urls'])) }}
            </h3>

            @if ($result['urls'] === [])
                <p class="ci-muted" style="margin: 0">{{ __('No cached page records a dependency on this.') }}</p>
            @else
                <ul class="ci-list">
                    @foreach (array_slice($result['urls'], 0, $limit) as $url)
                        <li>{{ $url }}</li>
                    @endforeach
                </ul>
                @if (count($result['urls']) > $limit)
                    <p class="ci-muted">{{ __('…and :count more', ['count' => count($result['urls']) - $limit]) }}</p>
                @endif
            @endif

            @if ($result['untracked'] !== [])
                <p class="ci-muted">
                    {{ trans_choice('Plus :count untracked cached page, which any save clears until it is rendered again.|Plus :count untracked cached pages, which any save clears until they are rendered again.', count($result['untracked'])) }}
                </p>
            @endif
        @endif

        @if ($result && $result['type'] === 'page')
            <h3>{{ $result['url'] }}</h3>
            <p class="ci-muted" style="margin: 0">
                {{ $result['cached'] ? __('Cached') : __('Not cached') }}
            </p>

            @if ($result['tags'] === [])
                <p class="ci-muted">
                    {{ $result['cached']
                        ? __('Cached but untracked. It will be cleared by the next save of anything, until it is rendered again.')
                        : __('Not in the graph. Render the page once so its dependencies are recorded.') }}
                </p>
            @else
                @if (in_array(\RoxDigital\CacheInvalidation\Tag::OVERFLOW, $result['tags'], true))
                    <p class="ci-muted">{{ __('This page exceeded the tag cap and is treated as depending on everything.') }}</p>
                @endif

                @foreach ($result['groups'] as $group => $tags)
                    <h3>{{ $group }} <span class="ci-muted">({{ count($tags) }})</span></h3>
                    <ul class="ci-list">
                        @foreach (array_slice($tags, 0, $limit) as $tag)
                            <li>{{ $tag }}</li>
                        @endforeach
                    </ul>
                    @if (count($tags) > $limit)
                        <p class="ci-muted">{{ __('…and :count more', ['count' => count($tags) - $limit]) }}</p>
                    @endif
                @endforeach
            @endif
        @endif
    </div>
</div>
