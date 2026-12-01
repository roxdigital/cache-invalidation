<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

use RoxDigital\CacheInvalidation\Recording\TrackingAugmentedVariables as Augmented;
use Statamic\Contracts\Data\Augmented as AugmentedContract;

/**
 * Swaps in an augmented instance that records the global set on first value
 * read; see TrackingAugmentedVariables. Shared by the Stache and Eloquent
 * variables classes.
 */
trait TracksVariableReads
{
    public function newAugmentedInstance(): AugmentedContract
    {
        return new Augmented(
            $this,
            app(DependencyRecorder::class),
            (string) $this->handle(),
            $this->locale() !== null ? (string) $this->locale() : null,
        );
    }
}
