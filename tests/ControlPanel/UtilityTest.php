<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\ControlPanel;

use Inertia\Inertia;
use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Actions\ShowCacheDependencies;
use RoxDigital\CacheInvalidation\ServiceProvider;
use RoxDigital\CacheInvalidation\Tests\Concerns\SeedsStaticCache;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Permission;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\Utility;

final class UtilityTest extends TestCase
{
    use SeedsStaticCache;

    private $superUser = null;

    #[Test]
    public function the_utility_is_registered_with_its_own_permission(): void
    {
        $this->assertNotNull(Utility::boot()->find(ServiceProvider::UTILITY));
        Permission::boot();
        $this->assertTrue(Permission::contains('access '.ServiceProvider::UTILITY.' utility'));
    }

    #[Test]
    public function the_page_is_an_inertia_page_with_the_graph_stats(): void
    {
        $this->cache('/about', ['entry:1']);
        $this->cache('/untracked', []);

        $response = $this->page([]);

        $this->assertSame('cache-invalidation::Overview', $response['component']);
        $this->assertEquals(['cached' => 2, 'tracked' => 1, 'untracked' => 1, 'tags' => 1, 'perPage' => 1], $response['props']['stats']);
        $this->assertNull($response['props']['result']);
    }

    #[Test]
    public function a_lookup_lists_what_saving_would_clear(): void
    {
        $this->cache('/about', ['global:footer']);
        $this->cache('/contact', ['global:footer']);

        $result = $this->page(['q' => 'global:footer'])['props']['result'];

        $this->assertSame('item', $result['type']);
        $this->assertCount(2, $result['urls']);
    }

    #[Test]
    public function a_page_url_lists_what_it_depends_on(): void
    {
        $this->cache('/about', ['entry:1', 'global:footer']);

        $result = $this->page(['q' => '/about'])['props']['result'];

        $this->assertSame('page', $result['type']);
        $this->assertTrue($result['cached']);
        $this->assertSame(['entry', 'global'], array_keys($result['groups']));
        $this->assertSame(1, $result['groups']['entry']['count']);
        $this->assertSame('entry:1', $result['groups']['entry']['items'][0]['tag']);
    }

    #[Test]
    public function a_page_can_be_looked_up_by_relative_path_absolute_url_or_bare_path(): void
    {
        $this->cache('/about', ['entry:1']);
        $base = app(\Statamic\StaticCaching\Cacher::class)->getBaseUrl();

        foreach (['/about', $base.'/about', 'about'] as $query) {
            $result = $this->page(['q' => $query])['props']['result'];

            $this->assertSame('page', $result['type'], $query);
            $this->assertSame(['entry:1'], $result['tags'], $query);
        }
    }

    #[Test]
    public function an_unresolvable_lookup_says_so_instead_of_failing(): void
    {
        $this->assertSame('unknown', $this->page(['q' => 'nonsense'])['props']['result']['type']);
    }

    #[Test]
    public function an_unreachable_graph_is_reported_on_the_page(): void
    {
        $graph = \Mockery::mock(\RoxDigital\CacheInvalidation\Graph\DependencyGraph::class);
        $graph->shouldReceive('stats')->andThrow(new \RuntimeException('graph is down'));
        $this->app->instance(\RoxDigital\CacheInvalidation\Graph\DependencyGraph::class, $graph);

        $props = $this->page([])['props'];

        $this->assertSame('graph is down', $props['error']);
        $this->assertNull($props['stats']);
    }

    #[Test]
    public function an_editor_without_the_permission_is_turned_away(): void
    {
        // Statamic answers an unauthorised Control Panel request with a redirect.
        Role::make('editor')->addPermission('access cp')->save();
        $this->actingAs(User::make()->email('editor@site.test')->assignRole('editor')->save());

        $this->get(Utility::find(ServiceProvider::UTILITY)->url())->assertRedirect();
    }

    #[Test]
    public function the_action_sends_the_editor_to_the_item_on_the_utility_page(): void
    {
        Collection::make('pages')->save();
        $entry = tap(Entry::make()->collection('pages')->slug('about'))->save();
        $this->actingAs(User::make()->makeSuper()->save());

        $action = new ShowCacheDependencies;

        $this->assertTrue($action->visibleTo($entry));
        $this->assertFalse($action->visibleTo(new \stdClass));
        $this->assertSame(
            Utility::find(ServiceProvider::UTILITY)->url().'?q='.$entry->id(),
            $action->redirect(collect([$entry]), []),
        );
    }

    #[Test]
    public function the_action_is_hidden_from_anyone_who_cannot_open_the_page(): void
    {
        Collection::make('pages')->save();
        $entry = tap(Entry::make()->collection('pages')->slug('about'))->save();
        Role::make('editor')->addPermission('access cp')->save();
        $this->actingAs(User::make()->email('editor@site.test')->assignRole('editor')->save());

        $this->assertFalse((new ShowCacheDependencies)->visibleTo($entry));
    }

    /**
     * The Inertia page object, asked for the way the Control Panel does.
     *
     * @param  array<string, string>  $query
     * @return array{component: string, props: array<string, mixed>}
     */
    private function page(array $query): array
    {
        // One user for the whole test: a second needs Statamic Pro.
        $this->actingAs($this->superUser ??= User::make()->makeSuper()->save());

        return $this->get(
            Utility::find(ServiceProvider::UTILITY)->url().($query ? '?'.http_build_query($query) : ''),
            ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()],
        )->assertOk()->json();
    }
}
