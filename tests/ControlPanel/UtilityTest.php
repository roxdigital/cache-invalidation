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

    #[Test]
    public function the_utility_is_registered_with_its_own_permission(): void
    {
        $this->assertNotNull(Utility::boot()->find(ServiceProvider::UTILITY));
        Permission::boot();
        $this->assertTrue(Permission::contains('access '.ServiceProvider::UTILITY.' utility'));
    }

    #[Test]
    public function the_page_shows_the_graph_and_answers_a_lookup(): void
    {
        $this->cache('/about', ['global:footer']);
        $this->cache('/contact', ['global:footer']);

        $html = $this->page(['q' => 'global:footer']);

        $this->assertStringContainsString('Saving it clears 2 pages', $html);
        $this->assertStringContainsString('/about', $html);
        $this->assertStringContainsString('/contact', $html);
    }

    #[Test]
    public function the_page_explains_a_page_url(): void
    {
        $this->cache('/about', ['entry:1', 'global:footer']);

        $html = $this->page(['q' => '/about']);

        $this->assertStringContainsString('entry:1', $html);
        $this->assertStringContainsString('global:footer', $html);
        $this->assertStringContainsString('Cached', $html);
    }

    #[Test]
    public function an_unresolvable_lookup_says_so_instead_of_failing(): void
    {
        $this->assertStringContainsString('Could not resolve', $this->page(['q' => 'nonsense']));
    }

    #[Test]
    public function what_was_typed_is_escaped(): void
    {
        $html = $this->page(['q' => '"><script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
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
     * The utility renders its Blade view into an Inertia page, so ask for the
     * page the way the Control Panel does and read the HTML out of its props.
     *
     * @param  array<string, string>  $query
     */
    private function page(array $query): string
    {
        $this->actingAs(User::make()->makeSuper()->save());

        $response = $this->get(
            Utility::find(ServiceProvider::UTILITY)->url().'?'.http_build_query($query),
            ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()],
        )->assertOk();

        return (string) $response->json('props.html');
    }
}
