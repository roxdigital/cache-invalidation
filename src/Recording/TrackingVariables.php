<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use Statamic\Globals\Variables;

/**
 * Statamic's global variables store builds its items with app(Variables::class),
 * so binding this subclass over that contract is enough to observe reads of every
 * global set.
 */
final class TrackingVariables extends Variables
{
    use TracksVariableReads;
}
