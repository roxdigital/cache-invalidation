<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

final class FileFormsFileSubmissionsTest extends MixedDriversTestCase
{
    protected function formsDriver(): string
    {
        return 'file';
    }

    protected function submissionsDriver(): string
    {
        return 'file';
    }
}
