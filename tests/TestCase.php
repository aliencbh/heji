<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;
use Tests\common\Support\TestDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        if (! is_file(dirname(__DIR__).'/.env.testing')) {
            throw new RuntimeException('Missing .env.testing. Configure the dedicated test database before running tests.');
        }

        $app = parent::createApplication();

        TestDatabaseGuard::assertSafe(
            (string) $app['config']->get('app.env'),
            $app->environmentFile(),
            $app->configurationIsCached(),
            (string) $app['config']->get('database.default'),
            (array) $app['config']->get('database.connections.pgsql'),
        );

        $identity = $app['db']->connection('pgsql')->selectOne(
            'select current_database() as database_name, current_user as user_name',
        );

        TestDatabaseGuard::assertIdentity(
            (string) $identity->database_name,
            (string) $identity->user_name,
        );

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
