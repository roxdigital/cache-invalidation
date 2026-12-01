<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Recording;

/**
 * Records a form when it is resolved, which is how the form fieldtype augments:
 * Forms\Fieldtype::augmentValue() calls Form::find() with the stored handle.
 *
 * Only find() is hooked. all() is control panel territory and should not mark a
 * page as depending on every form; neither driver's all() goes through find().
 *
 * Note that Statamic's own form templates wrap rendering in @nocache, so a
 * blueprint change already shows up without invalidation. This still matters for
 * form config that affects markup outside the nocache region, and for templates
 * that render a form directly.
 */
trait TracksFormLookups
{
    public function __construct(
        private readonly DependencyRecorder $recorder,
    ) {}

    public function find($handle)
    {
        $form = parent::find($handle);

        if ($form !== null && is_string($handle)) {
            $this->recorder->form($handle);
        }

        return $form;
    }
}
