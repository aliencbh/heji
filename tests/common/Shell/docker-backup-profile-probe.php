<?php

declare(strict_types=1);
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;

/*
 * Offline probe for the actual project's Laravel 13 configuration.
 * Never print exception messages, environment values, or credentials.
 * Run in a network-disabled, read-only temporary container.
 */

$profile = getenv('HEJI_SITE_PROFILE', true);
$expectedRedis = is_string($profile) && str_ends_with($profile, '.dev') ? 'redis-dev' : 'redis';
$stage = 'RUNTIME';
try {
    if (! in_array($profile, ['shop', 'stock', 'recipe', 'shop.dev', 'stock.dev', 'recipe.dev'], true)
        || ! function_exists('posix_geteuid') || posix_geteuid() === 0
        || getenv('HEJI_DOCKER_NETWORK', true) !== '1') {
        throw new RuntimeException;
    }

    $stage = 'BOOTSTRAP';
    require '/var/www/html/vendor/autoload.php';
    $app = require '/var/www/html/bootstrap/app.php';
    $app->bootstrapWith([
        LoadEnvironmentVariables::class,
        LoadConfiguration::class,
    ]);

    $stage = 'CONFIGURATION';
    $config = $app->make('config');
    $identity = 'heji_'.str_replace('.', '_', $profile);
    $expected = [
        'heji.profile' => $profile,
        'database.default' => 'pgsql',
        'database.connections.pgsql.driver' => 'pgsql',
        'database.connections.pgsql.host' => 'postgresql',
        'database.connections.pgsql.database' => $identity,
        'database.connections.pgsql.username' => $identity,
        'database.redis.default.host' => $expectedRedis,
        'database.redis.cache.host' => $expectedRedis,
        'database.redis.default.username' => $identity,
        'database.redis.cache.username' => $identity,
        'cache.default' => 'redis',
        'cache.stores.redis.connection' => 'cache',
        'cache.stores.redis.lock_connection' => 'cache',
        'heji.backups.directory' => '/var/www/html/storage/app/private/database-backups',
    ];
    foreach ($expected as $key => $value) {
        if ($config->get($key) !== $value) {
            throw new RuntimeException;
        }
    }
    foreach ([
        'database.connections.pgsql.port' => '5432',
        'database.redis.default.port' => '6379',
        'database.redis.cache.port' => '6379',
    ] as $key => $value) {
        if ((string) $config->get($key) !== $value) {
            throw new RuntimeException;
        }
    }
    if ($app->environmentFile() !== '.env.'.$profile) {
        throw new RuntimeException;
    }

    echo "PROFILE_CONFIGURATION_OK: {$profile}\n";
    exit(0);
} catch (Throwable $error) {
    if ($stage === 'BOOTSTRAP') {
        $message = $error->getMessage();
        foreach ([
            'Site database configuration mismatch' => 'DB_GUARD',
            'Site Redis configuration mismatch' => 'REDIS_GUARD',
            'Site cache configuration mismatch' => 'CACHE_GUARD',
            'Site session configuration mismatch' => 'SESSION_GUARD',
            'Site profile configuration mismatch' => 'PROFILE_GUARD',
            'Site queue configuration mismatch' => 'QUEUE_GUARD',
            'Site cookie configuration mismatch' => 'COOKIE_GUARD',
        ] as $prefix => $code) {
            if (str_starts_with($message, $prefix)) {
                $stage = $code;
                break;
            }
        }
    }
    $cached = isset($app) && $app instanceof Application && $app->configurationIsCached();
    fwrite(STDERR, 'PROFILE_CONFIGURATION_FAILED: '.$stage.($cached ? '_CACHE_PRESENT' : '')."\n");
    exit(1);
}
