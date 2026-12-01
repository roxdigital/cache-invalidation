<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording\Eloquent;

use RoxDigital\CacheInvalidation\Recording\TracksVariableReads;
use Statamic\Eloquent\Globals\Variables;

/**
 * The statamic/eloquent-driver variables class. The driver hydrates variables
 * with `app(Variables::class)::fromModel()`, whose `new static` resolves to
 * whichever class is bound — so binding this one is enough here too.
 */
class TrackingEloquentVariables extends Variables
{
    use TracksVariableReads;
}
