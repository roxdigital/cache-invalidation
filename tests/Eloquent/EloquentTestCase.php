<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Tests\Eloquent;

use Illuminate\Foundation\Testing\RefreshDatabase;
use RoxDigital\CacheInvalidation\Tests\Concerns\SeedsStaticCache;
use RoxDigital\CacheInvalidation\Tests\TestCase;
use Statamic\Eloquent\ServiceProvider as EloquentDriver;

/**
 * Every repository statamic/eloquent-driver can take over is switched to it, the
 * way its own suite does, against an in-memory database.
 */
abstract class EloquentTestCase extends TestCase
{
    use RefreshDatabase;
    use SeedsStaticCache;

    protected function getPackageProviders($app)
    {
        return [...parent::getPackageProviders($app), EloquentDriver::class];
    }

    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $driver = dirname((new \ReflectionClass(EloquentDriver::class))->getFileName(), 2);

        $app['config']->set('statamic.eloquent-driver', require $driver.'/config/eloquent-driver.php');

        collect($app['config']->get('statamic.eloquent-driver'))
            ->filter(fn ($config): bool => is_array($config) && isset($config['driver']))
            ->reject(fn ($config, string $key): bool => $key === 'sites')
            ->each(fn ($config, string $key) => $app['config']->set("statamic.eloquent-driver.{$key}.driver", 'eloquent'));
    }

    protected function defineDatabaseMigrations(): void
    {
        $driver = dirname((new \ReflectionClass(EloquentDriver::class))->getFileName(), 2);

        $this->loadMigrationsFrom($driver.'/database/migrations');
        $this->loadMigrationsFrom($driver.'/database/migrations/entries/2024_03_07_100000_create_entries_table_with_string_ids.php');
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('statamic.eloquent-driver.entries.model', \Statamic\Eloquent\Entries\UuidEntryModel::class);
    }
}
