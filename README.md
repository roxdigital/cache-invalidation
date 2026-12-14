# Cache Invalidation

Targeted static cache invalidation for Statamic, with no configuration.

Pages record what they read while they render. Saving content clears exactly the
cached pages that read it — no block index, no rule lists, nothing to maintain
when you add a pagebuilder block.

[![Latest Release](https://img.shields.io/github/v/release/roxdigital/cache-invalidation)](https://github.com/roxdigital/cache-invalidation/releases)
[![PHP](https://img.shields.io/badge/PHP-8.4%2B-blue)](https://www.php.net)
[![Statamic](https://img.shields.io/badge/Statamic-6.x-FF269E)](https://statamic.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-green)](LICENSE)

Requires PHP `^8.4`, Laravel `^12.0 || ^13.0`, Statamic `^6.31`. Works with both the
`half` and `full` static caching strategies, on single-site and
[multisite](#multisite) installs, with flat-file content and with
[`statamic/eloquent-driver`](#eloquent-driver) — per content type, so a site can mix
the two.

## Installation

Add the VCS source to your project's `composer.json`:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/roxdigital/cache-invalidation"
        }
    ]
}
```

```bash
composer require roxdigital/cache-invalidation
```

That's it. Nothing to publish, no migration, no configuration. The addon registers
itself as Statamic's invalidator and creates its own storage on first use. Verify
with:

```bash
php artisan cache-invalidation:doctor
```

## How it works

While a page renders, the addon watches what it reads and stores a set of tags
against its URL when the page enters the static cache:

```
https://site.test/over-ons
  entry:9f2c…              an entry it rendered
  collection:articles      a query it ran against a collection
  term:departments::sales
  global:footer
  form:contact
  asset:assets::team/ada.jpg
```

On save, the changed item is turned into the same tags and every URL carrying one
of them is cleared. The template is the only thing that decides what a page reads,
so there is no second copy of that knowledge to drift out of date.

**Item tags vs list tags.** A query pinned to ids — `Entry::find($id)`, an
`entries` field being augmented — records only those items, so a reusable block on
three pages clears only those three. Any other query also records a list tag for
its scope, because an entry created tomorrow has an id that is in no tag set yet;
`collection:articles` is what clears a "latest three articles" carousel.

**Nesting is free.** A reusable block's reads are the embedding page's reads, at any
depth. If page C embeds a block that pulls in a global and another entry, page C
carries all three dependencies and clears when any of them is saved.

### How reads are observed

Every piece of content in Statamic is fetched through a repository or a query
builder resolved from the container. The addon replaces those with subclasses, so
each read passes through it on the way to your template — nothing in your code
changes, and there is no scanning or parsing.

| Content | Where it is recorded (flat files) | Where it is recorded (Eloquent driver) |
|---|---|---|
| Entries | `EntryQueryBuilder::getFilteredKeys()` and `getItems()`; `EntryRepository` lookups | Every terminal of the driver's `EntryQueryBuilder`, and `transform()`; repository lookups |
| Terms | `TermQueryBuilder`, via a replaced `TermRepository::query()` | The driver's `TermQueryBuilder`; `TermRepository::find()` |
| Globals | `Variables::newAugmentedInstance()`, on first value read | The same, on the driver's `Variables` |
| Forms | `FormRepository::find()` | The same, on the driver's repository |
| Assets | `Assets\QueryBuilder::getFilteredKeys()` and `getItems()`; `AssetRepository::findById()` and `findByUrl()` | The driver's `AssetQueryBuilder`; the same repository lookups |
| Navigations | `NavigationRepository`, `NavTreeRepository`, and the `nav` tag | The driver's repositories, and the `nav` tag |

Stache entries hook `getFilteredKeys()` rather than `get()` because `count()` and
`pluck()` bypass `get()` entirely; `getItems()` then adds item tags for the entries
that survived `limit` and `offset`. An Eloquent builder has no single funnel, so every
method that reaches the database records the query's scope. Both drivers share the
logic that decides what a query depends on, so the same query records the same tags
wherever the content lives. A request-scoped recorder collects the tags, and the
cacher writes them against the URL as the page is stored.

Because the hooks sit at that level, how a template asks does not matter — a PHP
query in a `@php` block or view model, an Antlers tag (`<s:collection>`,
`<s:taxonomy>`, `<s:nav>`, `<s:form>`), an augmented field (`$block->entry`), or a
global off the cascade (`$footer->phone`) all pass through. What does not is content
fetched outside Statamic entirely; see [Data from outside Statamic](#data-from-outside-statamic).

This only runs on a cache miss — during a render you are already paying for. A
cached hit never reaches it.

### What a save clears

| Saved | Cleared |
|---|---|
| Entry | Its own URL and descendants, pages carrying `entry:{id}`, pages carrying its collection's list tag, pages that looked up its localizations (`origin:{id}`). Renamed: also pages linking to its descendants, or to entries of a collection mounted on it |
| Term | Pages carrying `term:{taxonomy}::{slug}` (the term id, in every locale) or `taxonomy:{handle}` |
| Global set | Pages that read it, in its site and every site that inherits from it — every page, if it is read in your layout |
| Form or forms blueprint | Pages rendering that form |
| Collection tree | Pages carrying that collection's list tag, pages linking to every entry whose position changed (moved branches included), plus the URLs Statamic reports as moved |
| Navigation | Pages that render it — every page, if it is in your layout. A tree save clears that tree's site only |
| Asset (focal point, alt text, replaced file, move) | Pages carrying `asset:{container}::{path}` under its new or old path, pages carrying `asset-container:{handle}` |

The cache is never flushed wholesale — URLs are invalidated individually, so
`nocache` regions survive and pages come back without a global re-render. Nothing
is special-cased either: a navigation or global that reaches every page does so
because it is recorded on every page, not because of a rule.

**Rendered output only.** Two kinds of read are deliberately excluded, because
recording them makes almost every save clear almost everything:

- **URL resolution and tree validation.** Statamic reads content to work out which
  entry a URL belongs to, and working out the URL of any entry in a structured
  collection — a link, an hreflang tag, a breadcrumb — validates the collection
  tree, which reads the whole collection. The page does not display that. What the
  link really depends on is covered precisely instead: tree saves and renames clear
  the pages linking to the entries whose URL they changed.
- **Navigation menus.** A nav is recorded as `nav:{handle}`, not as an `entry:` tag
  per menu item. Otherwise a menu in your layout would make every page depend on
  every page in it, and renaming one would clear the site.

The second is a deliberate trade-off: rename a page and its menu label stays stale on
already-cached pages until they clear for another reason. A page save clears where
that page is rendered *as content*; the menu is the navigation's concern, so **save
the navigation to update it everywhere**. That is the intended workflow — changing a
menu means editing the navigation.

**Safety net.** A URL that is cached but absent from the graph is treated as
depending on everything and cleared by the next save. That covers pages cached
before install and any recorder bug, so the failure mode is over-invalidation that
heals after one render rather than a page that stays stale unnoticed. Right after a
deploy that is every page; it drops to zero as pages render.

## Control Panel

**Utilities → Cache dependencies** answers the same two questions as `why` and
`affected`, for editors who do not use a terminal. It shows how many cached pages
have recorded dependencies, and one box looks things up:

- an entry, term or asset id, a global or form handle, or a tag like
  `collection:articles` lists the pages saving it would clear;
- a page URL or path (`/over-ons`) lists what that page depends on, grouped by kind.

Entries, terms and assets also get a **Cache dependencies** action in their
listings, which opens the page with that item already looked up.

The page is built from Statamic's own UI components, so it follows the Control
Panel's theme. Its assets are compiled and committed (`resources/dist`); after
changing `resources/js`, rebuild with `npm install && npm run build`.

Access is the `access cache-invalidation utility` permission, which super users
have and other roles can be given in the usual way.

## Commands

```bash
# What does this page depend on?
php artisan cache-invalidation:why https://site.test/over-ons

# What would clear if I saved this? Takes an entry id, term id,
# asset id, global handle, form handle, or a raw tag.
php artisan cache-invalidation:affected 9f2c1b4e-…
php artisan cache-invalidation:affected collection:articles

# Graph size and coverage of the static cache.
php artisan cache-invalidation:stats

# Clear pages carrying a tag. The counterpart to `affected`:
# preview with that, clear with this.
php artisan cache-invalidation:clear api:reviews

# Drop graph rows for URLs that are no longer cached, and shrink the
# sqlite file to fit. Safe to schedule; --dry-run reports first.
php artisan cache-invalidation:prune

# Deploy check — exits non-zero when invalidation cannot work.
php artisan cache-invalidation:doctor

# Run after upgrading Statamic: verifies the addon still fits this version.
php artisan cache-invalidation:selftest
```

`CACHE_INVALIDATION_DEBUG=true` adds an `X-Cache-Tags` header as pages are cached,
so you can read a page's dependencies in devtools.

## Multisite

Nothing to configure. With more than one site, tags are narrowed to the site a
read was limited to:

```
https://site.test/en/news
  collection:articles@en   a listing of English articles
  global:footer@en         the English footer's values
  nav:main@en              the English menu
  origin:9f2c…             "the English version of this entry"
```

Saving an English article clears English listings and leaves Dutch ones cached. A
save reaches every site that shows it, though:

- Globals inherit along the set's origins, so saving the Dutch footer also clears
  the English pages that fall back to it.
- Saving an entry re-saves its localizations, and each clears its own site.
- A term is tagged by id, which every localization shares, so a save in any
  locale reaches pages in every locale. Taxonomy listings are not narrowed to a
  site for the same reason.
- Looking up an entry in another site — `$entry->in('en')`, the entries fieldtype
  on a non-default site, an hreflang block — records `origin:{id}` rather than the
  whole collection, so translating an entry clears the pages that asked for it.

A query that is not limited to one site records the plain tag, which every save in
any site clears. Single-site installs record exactly what they always did.

## Eloquent driver

Nothing to configure either. Each content type is tracked through whichever
driver it is bound to, so moving entries to the database while keeping globals
in files works. `doctor` lists the driver per type:

```
  Tracking entries ................................. eloquent driver
  Tracking globals .................................... flat files
```

A repository bound to a class the addon does not know — a site's own, or a future
driver — is left in place and reported by `doctor`. Pages then depend on
everything: invalidation stays correct, but every save clears the cache, until the
addon learns that class.

## Fragment caching

A fragment served from cache reads nothing, so a page built around one would be
recorded without whatever the fragment shows — and would not clear when that
changed. The tags a fragment recorded are stored with it and replayed on every
hit, for:

- Statamic's `{{ cache }}` tag;
- `@cache` from [`ryangjchandler/blade-cache-directive`](https://github.com/ryangjchandler/blade-cache-directive), whose directives are re-registered with identical behaviour;
- your own code, through `CacheTags::remember()`:

```php
use RoxDigital\CacheInvalidation\Facades\CacheTags;

$footer = CacheTags::remember('footer', 3600, fn () => view('partials.footer')->render());
```

A plain `Cache::remember()` of rendered HTML is the one case this cannot see; use
`CacheTags::remember()` instead. A fragment cached before this was installed has
no stored tags, so a page served from it depends on everything until the fragment
expires or renders again.

## Navigation you build yourself

Statamic's `{{ nav }}` tag is handled already: the addon records the navigation
itself rather than every entry in it, so renaming a menu item does not clear the
whole site.

A menu assembled in your own PHP has no such treatment, and every entry it reads
becomes a dependency of every page carrying it. Wrap it:

```php
use RoxDigital\CacheInvalidation\Facades\CacheTags;

CacheTags::add('nav:main');

$menu = CacheTags::withoutRecording(fn () => $this->buildMenu());
```

Saving the navigation now clears the pages that render it; saving one page it
links to does not. The same applies to any furniture in a shared layout built
from content — a footer, a "latest posts" strip.

The trade-off is deliberate: that menu item keeps its old title on already-cached
pages until something clears them. `cache-invalidation:why` on any page shows
whether the treatment took, since the per-entry tags disappear.

## Keeping the graph bounded

The graph only learns about a URL by rendering it, so nothing removes a URL that
quietly falls out of the static cache. Over months the graph comes to describe
mostly pages that are no longer cached.

`cache-invalidation:stats` reports the gap. When it grows, prune:

```php
// routes/console.php
Schedule::command('cache-invalidation:prune')->weekly();
```

On sqlite this also reclaims the file. Deleting rows alone moves pages onto
sqlite's freelist and never shortens the file, so a graph that has been large
once stays large on disk; pruning and flushing both `VACUUM` afterwards.

## Configuration

Nothing needs setting. Publish it only to change a default:

```bash
php artisan vendor:publish --tag=cache-invalidation-config
```

| Key | Default | Effect |
|-----|---------|--------|
| `driver` | `sqlite` | `sqlite`, `database`, `redis` or `null` |
| `sqlite_path` | `storage/statamic/cache-invalidation.sqlite` | |
| `database_connection` | `null` | Connection for the `database` driver |
| `redis_connection` | `null` | Connection from `config/database.php` for the `redis` driver; `null` is the default one |
| `redis_prefix` | derived from `APP_URL` | Key prefix for the `redis` driver |
| `debug` | `false` | `X-Cache-Tags` header |

`sqlite` owns its own connection and creates its file and schema on first write, so
it needs no `DB_CONNECTION`. `database` keeps the graph in your app database
instead and needs `php artisan migrate`. `redis` keeps it in Redis (see below).
`null` records nothing, which clears the
whole cache on every save — a conservative fallback, not a production driver.

> The graph must be visible to every process that renders or invalidates pages. On
> a single server that is automatic; if web and queue run on separate filesystems,
> use `database` or `redis`.

### Redis

```dotenv
CACHE_INVALIDATION_DRIVER=redis
```

Uses the default connection from `config/database.php`, with phpredis or Predis.
Both directions of the graph are stored as sets, so finding the pages behind a tag
is one `SMEMBERS` per tag and a save never scans anything. Keys are prefixed with
`cache_invalidation:{host of APP_URL}:`, so sites sharing a Redis server keep
separate graphs; set `CACHE_INVALIDATION_REDIS_PREFIX` if two sites share a host.

Keep it out of a database that gets flushed on its own schedule. The graph has to
live exactly as long as the static cache does: a graph that vanishes leaves every
cached page untracked, which is safe but clears the whole cache on the next save.

## Data from outside Statamic

Entries, terms, globals and forms are observed automatically. Data that reaches a
template from somewhere else — an HTTP call, a custom Eloquent model, a file — is
not: nothing sees the read, and nothing knows when it changes. Declare both halves.

Declare it where it renders — `@cachetags('api:reviews')` in Blade, or
`CacheTags::add('api:reviews')` from a ViewModel or component — and clear it wherever
that data changes:

```php
use RoxDigital\CacheInvalidation\Facades\CacheTags;

CacheTags::invalidate('api:reviews');   // returns the number of URLs cleared
CacheTags::urlsFor('api:reviews');      // preview, without clearing
```

Tags are arbitrary strings; namespace them (`api:reviews`, not `reviews`) so they
cannot collide with a built-in. It works with built-in tags too, so
`CacheTags::invalidate('collection:articles')` clears every page listing articles.

Unlike a content save, this does not sweep up cached URLs that are missing from the
graph. That safety net exists so routine editing can never leave a page stale;
applying it here would make a targeted call clear everything right after a deploy.

## Events

`RoxDigital\CacheInvalidation\Events\PageDependenciesRecorded` is dispatched when a
page enters the static cache and its dependencies are written to the graph. It
carries the absolute `url` and the `tags` the render read, and never fires on a
cached hit.

```php
use RoxDigital\CacheInvalidation\Events\PageDependenciesRecorded;

Event::listen(function (PageDependenciesRecorded $event) {
    logger()->info("{$event->url} reads ".count($event->tags).' things');
});
```

A listener that throws is logged and ignored: the page is cached and recorded
either way.

## Upgrading from 1.x

Delete the rule keys from `config/cache_invalidation.php` — all of them are gone.
`cache-invalidation:doctor` lists any still present. A
`statamic.static_caching.invalidation.class` pointing at
`ContentDependencyInvalidator` can stay: the addon recognises its own class names
and upgrades the pin. Your own subclass is still respected, but
`customEntryUrls()` is gone — the relations it existed for are now observed.

Expect one round of broad invalidation after deploying while the graph fills.

## Upgrading Statamic

Recording works by subclassing Statamic internals, several of which are `protected`
and not public API. A Statamic upgrade can move them, so **run this addon's test
suite after bumping `statamic/cms`** — it is built to fail loudly on exactly these
seams rather than degrade quietly.

**From inside the site**, right after bumping `statamic/cms`:

```bash
php artisan cache-invalidation:selftest
```

It checks every seam twice against the Statamic version that site has installed:
structurally, that the methods and properties still exist; and behaviourally, by
recording against your own content and asserting the tags that come back. The second
kind is what matters — a method can survive a rename and still behave differently,
which is how every bug found while building this actually presented. Exits non-zero
on failure, so it can gate a Statamic upgrade in CI.

Checks that need content the site does not have are skipped, not failed.

The addon's own suite is the fuller check, but it can only run from a clone — its dev
dependencies are never installed in a site:

```bash
git clone git@github.com:roxdigital/cache-invalidation.git && cd cache-invalidation
composer install && composer test
```

What it extends, and the member that matters:

| Statamic class | Relied on |
|---|---|
| `Stache\Query\EntryQueryBuilder` | `getFilteredKeys()`, `getItems()`, `$collections`, `$wheres` |
| `Structures\Structure`, `CollectionTree`, `CollectionTreeDiff` | `validateTree()` (skipped by name), `diff()`, `ancestryChanged()` |
| `Entries\Entry` | `$origin`, `getOriginal()` before the write, `EntrySaving` |
| `Tags\Cache` | `isEnabled()`, `getCacheKey()`, `getCacheLength()` (private, read by reflection) |
| `StaticCaching\Invalidate` | `refreshNavByTree()`, resolved through the container |
| `statamic/eloquent-driver` builders | `transform()`, terminal methods, `$builder` |
| `Stache\Query\TermQueryBuilder` | `getFilteredKeys()`, `getItems()`, `$taxonomies` |
| `Stache\Repositories\EntryRepository` | `findByUri()` |
| `Stache\Repositories\TermRepository` | `query()`, `ensureAssociations()`, `$store` |
| `Stache\Repositories\NavigationRepository` | `findByHandle()`, `all()` |
| `Stache\Repositories\NavTreeRepository` | `find()` |
| `Globals\Variables` + `AugmentedVariables` | `newAugmentedInstance()`, `get()` |
| `Forms\FormRepository` | `find()` |
| `Tags\Nav` | `structure()` |
| `StaticCaching\Cachers\ApplicationCacher`, `FileCacher` | `cachePage()`, `getUrl()`, `isExcluded()` |
| `StaticCaching\DefaultInvalidator` | `getItemUrls()`, `$refreshing`, `$cacher` |
| `StaticCaching\StaticCacheManager` | `extend()`, and that custom creators receive the merged strategy config |

Three behavioural assumptions are worth naming, because a change there breaks
nothing visibly:

- **The `$wheres` array shape** (`type`, `column`, `operator`, `boolean`) decides
  whether a query counts as a lookup of specific items. A change here silently makes
  invalidation broader or — worse — narrower.
- **Tag classes resolve through the container** (`Tags\Loader::init`), which is how
  the nav tag is replaced without touching the tag registry.
- **`StaticCaching\Invalidate` is `ShouldQueue`** and drives invalidation from a
  fixed list of content events. Anything not on that list clears nothing; see
  [Not covered](#not-covered).

## Local development

Clone the addon inside a site and point Composer at the clone. Path repositories
symlink by default, so edits in `src/` take effect on the next request.

```bash
git clone git@github.com:roxdigital/cache-invalidation.git addons/roxdigital/cache-invalidation
```

```json
{
    "repositories": [
        { "type": "path", "url": "addons/roxdigital/cache-invalidation" }
    ]
}
```

```bash
composer require roxdigital/cache-invalidation:@dev
```

A class in a new subdirectory needs `composer dump-autoload` if the site uses an
optimised autoloader. To test a branch as a consumer would get it, require the
branch alias instead — `2.x-dev` for branch `v2`, not `dev-v2`.

The addon's own suite runs from its directory with `composer install && composer test`.

## Deploying

- **Clear the cache when you deploy code.** Templates, translations and PHP are not
  content, so nothing dispatches an event for them — change a Blade file and the
  cache keeps serving the old markup. `php artisan statamic:static:clear` belongs in
  your deploy script; this addon narrows content invalidation, not code deploys.
- Run `cache-invalidation:doctor` as a deploy step. It exits non-zero when
  invalidation cannot work, so a broken environment fails the pipeline instead of
  quietly serving stale pages.
- Restart your queue workers (`php artisan queue:restart`). A worker holds an open
  handle on the graph, and a deploy that replaces `storage/` leaves it writing to a
  file that no longer exists. The safety net turns that into over-invalidation
  rather than staleness, but a restart avoids it.
- Expect one broad invalidation after deploying. Every cached URL is untracked
  until it has been rendered again, so the first save clears more than usual.
  `cache-invalidation:stats` shows the graph filling up.
- On full measure, `statamic:static:warm` fills the graph promptly instead of
  lazily.

## Not covered

Statamic only dispatches invalidation events for content, and only some of it, so a
few changes clear nothing. None of these are silent in a surprising way — they are
listed so you know where the edges are.

- **Blueprints and fieldsets outside forms.** Adding a field to a collection
  blueprint can change every page of that collection; Statamic only routes the
  `forms` namespace to invalidation.
- **Users.** A user save dispatches nothing. If a template renders a user's name,
  rename them and it stays. Authors kept as entries are unaffected.
- **Templates, translations and code.** See Deploying above.

## Good to know

- Invalidation is one indexed lookup plus the deletes, and the URL map Statamic keeps
  per domain is read and written once per pass rather than once per URL cleared.
  Nothing walks content, which matters with a single queue worker or
  `QUEUE_CONNECTION=sync`, where it runs inside the editor's save request.
- A page with more than 2,000 dependencies is treated as depending on everything.
- On multisite, a save in one site leaves other sites' pages cached unless they
  show it, including by inheritance. See [Multisite](#multisite).

## License

Released under the [MIT License](LICENSE). Copyright © 2026 Rox Digital. Provided
**as is**, without warranty — invalidation decides what your visitors see, so
verify it against your own site before relying on it in production.

See [CHANGELOG.md](CHANGELOG.md) for release notes.
