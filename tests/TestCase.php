<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private const string DATABASE_PREFIX = 'laradar_test';

    /**
     * RefreshDatabase wipes whatever it is pointed at, so the check has to happen here, before any trait
     * is set up. A cached configuration would otherwise point the suite at a real database.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $this->guardDatabaseName('PostgreSQL', $app->make('db')->connection()->getDatabaseName());

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function guardDatabaseName(string $server, string $name): void
    {
        if (! str_starts_with($name, self::DATABASE_PREFIX)) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests against the %s database "%s": its name must start with "%s".',
                $server,
                $name,
                self::DATABASE_PREFIX,
            ));
        }
    }
}
