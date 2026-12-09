<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Contracts\Forms\FormRepository;
use Statamic\Contracts\Forms\Submission;
use Statamic\Eloquent\Forms\Submission as EloquentSubmission;

/**
 * A site can keep forms in files and store only their submissions in the
 * database. Swapping the form repository must not take the Submission binding
 * away from the Eloquent driver.
 */
final class MixedDriversTest extends EloquentTestCase
{
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('statamic.eloquent-driver.forms.driver', 'file');
    }

    #[Test]
    public function submissions_stay_eloquent_when_only_forms_are_file_backed(): void
    {
        $this->assertInstanceOf(EloquentSubmission::class, app(Submission::class));
    }

    #[Test]
    public function the_form_repository_is_still_tracked(): void
    {
        $this->assertInstanceOf(
            \RoxDigital\CacheInvalidation\Recording\TrackingFormRepository::class,
            app(FormRepository::class),
        );
    }
}
