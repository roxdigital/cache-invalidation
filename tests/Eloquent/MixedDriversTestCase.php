<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

use PHPUnit\Framework\Attributes\Test;
use RoxDigital\CacheInvalidation\Recording\Eloquent\TrackingEloquentFormRepository;
use RoxDigital\CacheInvalidation\Recording\TrackingFormRepository;
use Statamic\Contracts\Forms\Form;
use Statamic\Contracts\Forms\FormRepository;
use Statamic\Contracts\Forms\Submission;

/**
 * Forms and their submissions are separate stores in statamic/eloquent-driver, and
 * a site can mix them. The addon only observes form definitions; swapping the form
 * repository must leave every binding the driver made — Form and Submission
 * included — exactly as the driver left it, in every combination.
 */
abstract class MixedDriversTestCase extends EloquentTestCase
{
    abstract protected function formsDriver(): string;

    abstract protected function submissionsDriver(): string;

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('statamic.eloquent-driver.forms.driver', $this->formsDriver());
        $app['config']->set('statamic.eloquent-driver.form_submissions.driver', $this->submissionsDriver());
    }

    #[Test]
    public function the_drivers_bindings_survive_the_swap(): void
    {
        $this->assertSame(
            $this->formsDriver() === 'eloquent' ? \Statamic\Eloquent\Forms\Form::class : \Statamic\Forms\Form::class,
            get_class(app(Form::class)),
        );

        $this->assertSame(
            $this->submissionsDriver() === 'eloquent' ? \Statamic\Eloquent\Forms\Submission::class : \Statamic\Forms\Submission::class,
            get_class(app(Submission::class)),
        );
    }

    #[Test]
    public function the_form_repository_still_records_lookups(): void
    {
        $this->assertInstanceOf(
            $this->formsDriver() === 'eloquent' ? TrackingEloquentFormRepository::class : TrackingFormRepository::class,
            app(FormRepository::class),
        );
    }
}
