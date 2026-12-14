<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

final class EloquentFormsEloquentSubmissionsTest extends MixedDriversTestCase
{
    protected function formsDriver(): string
    {
        return 'eloquent';
    }

    protected function submissionsDriver(): string
    {
        return 'eloquent';
    }
}
