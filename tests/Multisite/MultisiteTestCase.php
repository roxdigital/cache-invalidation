<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Multisite;

use RoxDigital\CacheInvalidation\Tests\Concerns\SeedsStaticCache;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use Statamic\Facades\Blink;
use Statamic\Facades\Site;

/**
 * Two sites on one domain, Dutch at the root and English under /en/ — the shape
 * of a typical multisite install, and of the one these tests were written for.
 */
abstract class MultisiteTestCase extends TestCase
{
    use SeedsStaticCache;

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('statamic.system.multisite', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Site::setSites([
            'nl' => ['name' => 'Nederlands', 'locale' => 'nl_NL', 'url' => 'http://localhost/'],
            'en' => ['name' => 'English', 'locale' => 'en_US', 'url' => 'http://localhost/en/'],
        ]);
    }

    /**
     * Statamic memoises lookups in Blink for the rest of the request. A test
     * that sets content up and then "renders" has to start from the state a
     * fresh request would.
     */
    protected function freshRequest(string $site = 'nl'): void
    {
        Blink::flush();
        Site::setCurrent($site);
    }
}
