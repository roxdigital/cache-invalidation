<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Structures\Structure;

/**
 * Recognises reads Statamic makes for its own bookkeeping while a template asks
 * for something else.
 *
 * The one that matters is structure-tree validation. Working out the URL of an
 * entry in a structured collection runs Structure::validateTree(), which plucks
 * every entry of that collection for the site to check the tree against it. A
 * template that renders one link to one page therefore ran a list query over the
 * whole collection, and recorded the collection's list tag — so on a multisite
 * install with hreflang links, every page depended on every page.
 *
 * What a rendered URL really depends on is covered without it: the linked entry
 * is recorded by the lookup that produced it, a slug change clears the pages
 * showing its descendants (see TagResolver), and a tree save clears the pages
 * showing the entries whose position changed.
 *
 * Detected from the call stack because neither the structure nor the tree is
 * resolved through the container. Only list queries pay for the check, the
 * stack is walked a fixed depth, and selftest verifies the seam on every
 * Statamic upgrade.
 */
final class InternalReads
{
    private const DEPTH = 24;

    public static function isTreeValidation(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, self::DEPTH) as $frame) {
            if (($frame['function'] ?? null) === 'validateTree'
                && isset($frame['class'])
                && is_a($frame['class'], Structure::class, true)) {
                return true;
            }
        }

        return false;
    }
}
