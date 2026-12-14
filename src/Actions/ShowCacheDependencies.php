<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Actions;

use RoxDigital\CacheInvalidation\ServiceProvider;
use Statamic\Contracts\Assets\Asset;
use Statamic\Contracts\Entries\Entry;
use Statamic\Contracts\Taxonomies\Term;
use Statamic\Actions\Action;
use Statamic\Facades\User;

/**
 * "Which pages does saving this clear?" from the item's own listing.
 *
 * Does nothing itself: the answer is on the utility page, so this only sends the
 * editor there with the item already looked up.
 */
final class ShowCacheDependencies extends Action
{
    protected $confirm = false;

    public static function title()
    {
        return __('Cache dependencies');
    }

    public function visibleTo($item)
    {
        return ($item instanceof Entry || $item instanceof Term || $item instanceof Asset)
            && $this->allowed(User::current());
    }

    public function visibleToBulk($items)
    {
        return false;
    }

    public function authorize($user, $item)
    {
        return $this->allowed($user);
    }

    public function run($items, $values)
    {
        //
    }

    public function redirect($items, $values)
    {
        return ServiceProvider::utilityUrl(['q' => $items->first()->id()]);
    }

    private function allowed($user): bool
    {
        return $user !== null && $user->can('access '.ServiceProvider::UTILITY.' utility');
    }
}
