# Changelog

All notable changes to this project will be documented in this file.

## [2.3.0] - 2026-12-14

The Cache dependencies utility is redesigned, translated, and shows names instead
of ids. Nothing to change on upgrade.

### Added

- **Names and links for dependencies.** A page's dependencies are listed by title
  (entries, terms, assets, collections, globals, navigations, forms) with the
  collection and site as a hint, and each links to its Control Panel page. The raw
  tag is still shown, and anything deleted since the page was cached stays as its
  tag.
- **Dutch translation** of the utility, the action and the page.
- **Relative and absolute lookups.** `/contact`, `contact` and a full URL all find
  the page, on every site origin and with or without a trailing slash. `why`
  accepts the same.

### Changed

- The utility page was redesigned: three stat cards, dependencies grouped by kind,
  clickable example pages, and styling on the Control Panel's own theme so it
  follows light and dark mode.

## [2.2.0] - 2026-12-14

A Redis graph driver, a Control Panel view of what pages depend on, and an event
for host apps. Nothing to change on upgrade.

### Added

- **Redis graph driver.** `CACHE_INVALIDATION_DRIVER=redis` keeps the graph in
  Redis, for deploys where web and queue run on different machines and a SQLite
  file cannot be shared. Both directions are stored as sets, so a lookup is one
  `SMEMBERS` per tag and a save never scans. Works with phpredis and Predis, uses
  the default Redis connection unless `redis_connection` says otherwise, and keys
  are prefixed from `APP_URL` so sites can share a server (`redis_prefix`
  overrides it). `doctor` reports the connection. The whole test suite runs
  against it in CI.
- **Cache dependencies utility.** Utilities → Cache dependencies shows how many
  cached pages have recorded dependencies, and looks up either what saving an
  entry, term, asset, global, form or tag would clear, or what a given page
  depends on. Entries, terms and assets get a matching "Cache dependencies"
  action in their listings. It has its own `access cache-invalidation utility`
  permission.
- **`PageDependenciesRecorded` event**, dispatched with the URL and tags when a
  page enters the static cache. Never fires on a cached hit; a listener that
  throws is logged and cannot break the render.

### Changed

- `cache-invalidation:why` and `cache-invalidation:affected` now share their
  lookups with the Control Panel. Their output is unchanged.

## [2.1.2] - 2026-12-09

### Fixed

- A site that keeps forms in files but stores form submissions with
  `statamic/eloquent-driver` could no longer save a submission: the form
  repository swap re-applied the file-backed `Submission` binding over the
  Eloquent one, so saving failed with `Call to undefined method
  Statamic\Forms\Submission::toModel()`. Swapping a repository no longer
  re-applies its bindings; the original registration already made them.

## [2.1.1] - 2026-12-09

### Fixed

- With `share_errors` enabled, an error page served from the shared copy and cached under its real URL (for example a second 404) now inherits the shared page's dependencies. Before, it only recorded the lookup that resolved the URL, so saving a navigation or global left that copy stale.

## [2.1.0] - 2026-12-01

Multisite and `statamic/eloquent-driver` are now supported out of the box, and
saves clear far fewer pages without leaving any stale.

### Added

- **Eloquent driver support.** Entries, terms, globals, navigations, navigation
  trees, forms and assets stored through `statamic/eloquent-driver` are recorded
  exactly like flat-file content, per content type, so a site can mix drivers.
  Before this the addon bound its flat-file repositories over the driver's,
  pointing every read at a store the driver had switched off.
- **Multisite precision.** On an install with more than one site, list tags are
  narrowed to the site a read was limited to (`collection:articles@en`), as are
  globals (`global:footer@en`) and navigation trees (`nav:main@en`). A save clears
  its own site, plus every site whose globals inherit from it. Single-site
  installs record exactly what they did before.
- **Fragment caches keep their dependencies.** A fragment served from cache reads
  nothing, so the page around it was recorded without the navigation, globals or
  entries inside it. Statamic's `{{ cache }}` tag and `@cache` from
  `ryangjchandler/blade-cache-directive` now store the tags a fragment recorded
  and replay them on every hit, and `CacheTags::remember()` does the same for a
  site's own `Cache::remember()` of rendered output. A fragment cached before the
  upgrade replays "depends on everything" until it renders again.
- `doctor` reports which driver each content type is tracked through, and the
  site count on multisite. `selftest` checks the new seams, including the
  eloquent driver's when it is installed.
- Octane: the recorder is reset on every request.

### Changed

- **Linking to a page no longer makes a page depend on every page.** Working out
  a structured entry's URL makes Statamic validate the collection tree, which
  reads the whole collection, and that was recorded as the collection's list tag.
  On a multisite install every hreflang link did it, so every page carried
  `collection:pages` and any page save cleared the entire site. Tree validation
  is now skipped, and the URLs it stood for are cleared precisely instead: a
  tree save clears pages linking to every entry whose position changed (moved
  branches included), and renaming a page clears pages linking to its
  descendants — and, through any collection mounted on it or on one of them, to
  every entry whose URL runs through it.
- `{{ structure }}` and `{{ children }}` are recorded the way `{{ nav }}` is: as
  the navigation, or as the collection whose tree they list (scoped to the site
  rendered), not as every page they link to.
- **Localization lookups are precise.** `Entry::in($site)` — which the entries
  fieldtype runs for every reference on a non-default site — recorded the whole
  collection. It now records `origin:{id}`, which only creating, deleting or
  re-pointing a localization of that entry resolves.
- A navigation tree save is passed to the invalidator as the tree, so editing
  one site's menu no longer clears the menu on every site.
- A repository bound to a class the addon does not recognise is left in place
  and reported by `doctor`; pages then depend on everything rather than silently
  missing those reads.
- `statamic/cms` now requires `^6.31`, the lowest version the suite installs and
  passes on. CI runs lowest and stable dependencies on PHP 8.4 and 8.5.

### Fixed

- Terms with a localized slug are recorded by id. A page in one locale recorded
  the localized slug while a save in the default locale resolved the default one,
  so pages showing an inherited term value stayed stale.
- The Eloquent driver memoises lookups in Blink, so an entry first resolved while
  recording was suppressed (a navigation, URL resolution) was served from memory
  later in the render and recorded by nobody. Repository lookups are now recorded
  wherever they are served from.
- `pluck()`, `count()` and `exists()` read values without building entries, so a
  query pinned to ids recorded nothing for them — on the Eloquent driver, which
  answers `pluck()` of an entry column straight from the database, not even the
  collection. They now record the ids asked for, or the query's scope. Anything
  else that falls through to the Eloquent builder and returns a result, such as
  `doesntExist()` or `value()`, records the scope too.
- On the Eloquent driver, a term query on `slug` without a taxonomy was treated as
  a lookup of known terms; a term created later with that slug in another
  taxonomy never reached the page.
- Tags longer than 191 characters (long asset paths) are stored hashed, so the
  `database` driver's indexed column cannot reject the row and leave the page
  untracked.

### Upgrading

Nothing to change. Existing graph rows stay valid: saves resolve the unscoped
tags they carry as well as the new scoped ones, and a term save also resolves
the localized-slug tags pages recorded before. Expect one round of broader
invalidation as pages re-render with their new, narrower tags.

## [2.0.3] - 2026-11-10

### Fixed

- Host apps can mock Statamic's facades again. Laravel builds an
  `Entry::shouldReceive()` mock from the class the facade resolves to, which is
  this addon's tracking repository once it is installed, and those were final —
  so every site test mocking `Entry`, `Term`, `Nav`, `Form` or `Asset` threw as
  soon as the site upgraded to 2.x. The replaced repositories are no longer final.

## [2.0.2] - 2026-11-10

### Fixed

- Saving an asset now clears the pages that show it. Setting a focal point,
  editing alt text, replacing the file or moving it cleared nothing before: the
  focal point lives in the asset's own meta rather than in the entry, so no entry
  save reached the page, and asset reads were never recorded. They are now, as
  `asset:{container}::{path}` for the assets a page shows and
  `asset-container:{handle}` for a page that lists a container — the same item
  and list split entries use. The assets fieldtype is an item lookup, so an image
  field adds one tag per image and no list tag. A moved asset also clears pages
  carrying its old path. `cache-invalidation:affected` accepts asset ids.

## [2.0.1] - 2026-09-22

### Added

- `CacheTags::withoutRecording()`, for navigation and other shared-layout
  furniture a site assembles in its own PHP. Statamic's `{{ nav }}` tag was
  already recorded as the navigation rather than as every entry in it; a menu
  built by hand had no equivalent, so each of its entries became a dependency of
  every page carrying it.
- `cache-invalidation:prune`, which drops graph rows for URLs that are no longer
  in the static cache. Nothing removed them before — rows are only ever replaced
  by rendering the same URL again — so the graph grew without bound.

### Fixed

- The sqlite graph now reclaims its file. `DELETE` moves pages onto sqlite's
  freelist without shortening the file, and under WAL a `VACUUM` alone is not
  enough either, so a graph that had been large once stayed large on disk: one
  site was carrying a 251 MB file holding 18 MB of rows. Flushing and pruning
  now `VACUUM` and checkpoint.

## [2.0.0] - 2026-09-15

Invalidation is now derived from what pages actually read, instead of from rules
describing what they might read. There is no configuration to write.

The 1.x design kept a hand-maintained map of block types and field handles that
had to mirror the templates. It drifted silently — a URL that no longer resolved
invalidated nothing, and a relation rendered outside the `pagebuilder` field was
invisible to the block index by construction. The template already knows what it
renders; v2 observes it rather than restating it.

### Added

- A `url -> tags` dependency graph, recorded while a page renders and written when
  it enters the static cache. Works identically on the `half` and `full`
  strategies.
- Read recording for entries, terms, globals and forms, hooked at the query
  builder, repository and augmentation level rather than in templates.
- Item tags versus list tags: a query pinned to ids records only those items, while
  any other query also records its collection or taxonomy, so an entry created
  later still invalidates listings that have never seen it.
- Storage drivers: `sqlite` (default, owns its own connection and schema, needs no
  database configured), `database` (opt-in, with a migration), and `null` (records
  nothing, so every save clears everything).
- A safety net: any cached URL absent from the graph is treated as depending on
  everything. Covers pages cached before install, a lost graph, and recorder bugs,
  so the failure mode is over-invalidation that heals after one render rather than
  a page that stays stale with no symptom.
- `cache-invalidation:why`, `:affected`, `:stats`, `:clear` and `:doctor`. `affected`
  answers "what clears if I save this?" before saving — the question the 1.x design
  could not be asked. `doctor` exits non-zero when invalidation cannot work, so a
  broken environment fails a deploy.
- `cache-invalidation:selftest`, which verifies the Statamic integration from inside
  a site. Recording subclasses Statamic internals, several of them `protected` and
  so outside semver, and the addon's own suite cannot run from a site because its
  dev dependencies are never installed there. This checks each seam structurally by
  reflection and behaviourally by recording against the site's own content, which is
  the kind of break reflection cannot see. Read-only, skips checks the site has no
  content for, and exits non-zero so it can gate a Statamic upgrade in CI.
- An `X-Cache-Tags` header behind `CACHE_INVALIDATION_DEBUG`.
- A public API for data this addon cannot observe — an HTTP call, a custom Eloquent
  model, a file. `CacheTags::add()` (or `@cachetags(...)`) declares the dependency
  where it is rendered, `CacheTags::invalidate()` clears it wherever that data
  changes, and `cache-invalidation:clear` does the same from the command line.
  Unlike a content save this does not sweep up untracked URLs, so a targeted call
  stays targeted right after a deploy.
- A test suite: 74 tests over Testbench, asserting recording through real queries
  against real content and invalidation through real save events. Mutation-checked,
  and verified to fail against the bugs it covers.

### Changed

- The whole cache is no longer flushed for globals, navigations, form blueprints or
  collection trees. URLs are invalidated individually, so `nocache` regions and the
  graph survive.
- Navigations are tagged where they render, so one used on a handful of pages clears
  only those. A nav in the shared layout still reaches every page, but as a
  consequence of where it is used rather than a special case.
- Two kinds of read are excluded from recording, because both made almost every save
  clear almost everything. Statamic's URL resolution, which for a structured
  collection validates the whole collection tree; and navigation menus, where the
  nav is recorded as `nav:{handle}` rather than as an `entry:` tag per menu item.

  The navigation exclusion is a deliberate trade-off: renaming a page leaves its
  menu label stale on already-cached pages until they clear for another reason, and
  saving the navigation clears them. A page save clears where that page is rendered
  as content.

  Measured on a 215-page site: 31.9 tags per URL where recording everything gave
  68.6, and a page save clears a median of 1 URL where before it cleared all of
  them. 19 of 25 sampled pages clear 0–5 URLs. Saving a navigation clears all 215,
  because all 215 render it.
- Globals invalidate only where they are read. A set rendered in the layout still
  reaches every page; one rendered by a single block reaches that block's pages.
- Form blueprint saves clear the pages rendering that form instead of the entire
  site.
- The addon now claims Statamic's invalidator when the configured class is one of
  its own, not only when the config is null. Sites pin it by name, and a 1.x pin
  would otherwise fatal on a class that no longer exists.

### Fixed

- A save no longer leaves pages stale when it clears a large number of URLs.
  Statamic keeps one URL map per domain and rewrites all of it for every URL it
  clears, so invalidating n URLs out of a map of m cost O(n*m). On a site with a
  few thousand cached URLs that is a few hundred kilobytes rewritten thousands of
  times per save, each write taking an exclusive lock that live traffic is
  contending for on every uncached render. The queued
  `Statamic\StaticCaching\Invalidate` job ran past its timeout and was killed
  part-way through the list, so every URL it had not reached yet went on serving
  the old page. Nothing said so: the only trace was a `TimeoutExceededException`
  in `failed_jobs`, while the editor saw a saved entry that never appeared. The
  map is now read once and written once per domain actually touched, whatever the
  size of the batch — Statamic's own matching, response deletion and events are
  left exactly as they are. The `full` strategy still scans its cache directory
  once per URL, which is Statamic's own `FileCacher` and unchanged here.
- Invalidation no longer hands the cacher URLs that are not cached any more. The
  graph outlives the cache by design — rows are pruned as they are invalidated,
  not when a page falls out — so on a site that has been up for a while a tag
  routinely resolves to two or three times as many URLs as the cache holds, and
  every one of those costs a lookup that can only miss. They are now filtered out
  before the cacher sees them. A cacher whose contents cannot be enumerated still
  receives the full set: an empty list there means "unknown", not "nothing is
  cached", and narrowing against it would clear nothing at all.
- A host app whose `statamic.static_caching.invalidation.rules` is the string
  `all` no longer fatals the moment static caching is switched on. Statamic
  documents that value and checks for exactly it in
  `DefaultInvalidator::invalidate()`, so a stock config hit
  `TypeError: GraphInvalidator::__construct(): Argument #2 ($rules) must be of
  type ?array, string given` during boot. Any non-array value is now normalised
  to `[]`: `all` means flush everything on any save, which is precisely the
  behaviour the graph replaces, so it must not reach the parent.
- Globals no longer come back from the cache as `__PHP_Incomplete_Class`. Laravel
  unserializes cache payloads against an allow list when
  `cache.serializable_classes` holds an array, and Statamic fills that array with
  its own classes. Binding `TrackingVariables` over the `Variables` contract meant
  the globals store cached items of a class nobody had allowed, so the next method
  call on a global set fatalled — on every page, since layouts read globals. The
  addon now adds its own cached classes to that allow list, leaving the host's
  entries and the unrestricted `null`/`true` settings untouched.
- Custom query scopes now work on the tracking entry and term query builders.
  Statamic keys its scope registry on the exact builder class, so a scope a site
  registered against `Stache\Query\EntryQueryBuilder` was invisible to the
  subclass this addon substitutes, and calling it fatally threw
  `BadMethodCallException: Call to undefined method ...::yourScope()`. The
  ordering was not a fluke: addons boot inside `$app->booted()`, so a site's own
  `boot()` always registers its scopes before this addon rebinds the builder. A
  scope registered against any ancestor of a tracking builder now applies to it.
- `Invalidator::refresh()` is honoured. `DefaultInvalidator` flips its `$refreshing`
  flag before delegating to `invalidate()`, which 1.x overrode without checking, so
  `statamic.static_caching.background_recache` hard-purged instead of refreshing.
- Relations rendered outside the `pagebuilder` field — an entry's `author`,
  `category`, a hero fieldset, entry links inside Bard — now invalidate. The 1.x
  block index only read `$entry->get('pagebuilder')`, and the
  `['collection' => …, 'field' => …]` rule existed to patch that hole by walking a
  whole collection on every save.

### Removed

- Every rule key: `pagebuilder_collections`, `collection_entry_rules`,
  `collection_urls`, `globals_flush_all`, `navs_flush_all`,
  `collection_trees_flush_all`, `forms_flush_all`, `global_target_blocks`,
  `global_urls`, `taxonomy_target_blocks`, `taxonomy_urls`.
  `cache-invalidation:doctor` reports any still present in a published config.
- The block index and its supporting classes, along with `customEntryUrls()`. The
  relations that hook existed for are now observed.

## [1.2.0] - 2026-07-29

### Added

Two rule types for `collection_entry_rules`, so dependencies rendered by a
collection's own template no longer need a site-specific invalidator subclass.
Both resolve URLs without the block index, which by design only sees pagebuilder
blocks.

- `['parent' => true]` — clears the saved entry's parent page, for a structured
  collection whose parent template lists its children. Opt-in per collection
  rather than automatic: in a collection mounted at the site root, a top-level
  entry's `parent()` is the root itself, so applying it everywhere would clear
  the home page on every save.
- `['collection' => 'handle', 'field' => 'field_handle']` — clears the URL of
  every entry in that collection whose field references the saved entry. The
  inverse of a block rule; use it for relations rendered by a template, such as
  an article detail page showing its author. Walks the named collection on each
  save of the source collection.

### Fixed

- `blockMatchesAnyRule` no longer reads `$rule['block']` unguarded; rules are
  partitioned by type first. Previously a rule without a `block` key raised an
  undefined-key warning and then silently matched nothing.
- `indexRelevantFields` now only collects `field` from `block` rules. A
  `collection` rule's `field` names a field on an entry, not on a block, so
  including it kept unnecessary keys in the block index.

Backwards compatible: existing rules all carry a `block` key and behave
identically, and both new rule types are inert unless configured.

## [1.1.0] - 2026-07-29

## What's Changed
* fix: close static-cache invalidation gaps by @Bahbv in https://github.com/roxdigital/cache-invalidation/pull/1

## New Contributors
* @Bahbv made their first contribution in https://github.com/roxdigital/cache-invalidation/pull/1

**Full Changelog**: https://github.com/roxdigital/cache-invalidation/compare/v1.0.4...v1.1.0

### Fixed

- The block index cache key is now fingerprinted with `collection_entry_rules` and
  `pagebuilder_collections`. The index only stores the block fields named in those
  rules, so an index built under an older rule set was missing the keys new rules
  match on — adding a field-scoped rule silently matched nothing until something
  else happened to clear the index.
- `customEntryUrls()` now always applies. It previously ran only for collections
  with no rules, which made the documented extension point unreachable for exactly
  the collections that need it: having block rules does not mean those rules cover
  every way a collection's entries surface.
- `EntryReferenceExtractor` now resolves `entry::<id>` (link fieldtype) and
  `statamic://entry::<id>` (Bard hrefs), and no longer stops at a UUID-shaped `id`
  key instead of descending into the rest of the array.
- Saving a collection tree clears the block index. The index is keyed on
  `absoluteUrl()`, and Statamic purges moved URLs straight through the cacher
  without going via the invalidator, so nothing cleared the index after a move; a
  pure reorder dispatches no move event at all.
- The `$rules` contextual binding is now also registered for the class named in
  `statamic.static_caching.invalidation.class`. Contextual bindings are keyed on
  the exact concrete, so pointing the config at a subclass previously threw
  `BindingResolutionException` on the first save unless the host app duplicated
  the binding.

### Added

- `collection_trees_flush_all` — collections whose tree order drives shared output
  (a nav or breadcrumbs built from the page tree) and so must flush the whole cache
  on reorder. Empty by default.

All changes are backwards compatible: no constructor signatures changed, the new
config key defaults to empty, and reference extraction only ever matches more.

## [1.0.4] - 2026-07-28

### Added

- `FlushStaticCacheOnFormBlueprintSaved` — flushes the entire static cache when a form blueprint is saved, so changed form fields are reflected on every page that embeds the form. Toggle with the `forms_flush_all` config option.
- `StaticCacheFlusher` — single place for full-cache flushes, used by the global/nav flush-all rules as well as form blueprint saves.

### Fixed

- Full flushes now go through Statamic's `StaticCache` manager instead of the cacher directly, so they behave exactly like `statamic:static:clear`. Flushing the cacher alone left `nocache::` regions and sessions behind (they are not tracked in the cacher's URL list), and never flushed a dedicated `static_cache` store wholesale. Cached pages — including shared error pages such as the 404 — were already cleared either way; the leak was nocache regions surviving a flush and being restored into freshly rendered pages.

## [1.0.3] - 2026-06-02

### Fixed
- Made gh actions work with node24

## [1.0.2] - 2026-06-02

### Fixed
- Fixed release workflow

## [1.0.1] - 2026-06-02

### Added
- First release

## [1.0.0] - 2026-06-02

### Added

- `ContentDependencyInvalidator` — replaces Statamic's default invalidator with targeted, pagebuilder-aware cache invalidation.
- `PagebuilderDependencyScanner` — builds and maintains a `url → blocks[]` index in the Laravel cache so invalidation decisions require no live database queries.
- `PagebuilderBlockResolver` — resolves a page entry's block list, expanding `reusable_block` references inline with circular-reference protection.
- `EntryReferenceExtractor` — safely extracts Statamic entry UUIDs from any field value shape (string, array, Collection, augmented Entry).
- Config-driven rules for globals, navigations, collection entries, and taxonomy terms.
- Support for block-type targeting, field-level entry reference matching, and explicit URL lists.
- `customEntryUrls()` extension point for site-specific subclasses.
- Slim index storage — only `type` and rule-referenced fields are persisted, discarding rich-text and other large values.
