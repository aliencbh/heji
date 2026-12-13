<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

// Run each real Laravel bootstrap in an isolated PHP process. No project dotenv
// files, project cache files or databases are changed by these tests.
function hejiProfileBootstrap(string|false $profile, array $files = [], array $overrides = [], array $arguments = []): Process
{
    $root = dirname(__DIR__, 3);
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'heji-profile-'.bin2hex(random_bytes(12));
    $filesystem = new Filesystem;
    $filesystem->ensureDirectoryExists($base.'/config');
    $filesystem->ensureDirectoryExists($base.'/bootstrap/cache');

    try {
        $filesystem->copy($root.'/config/heji.php', $base.'/config/heji.php');
        $filesystem->copy($root.'/config/database.php', $base.'/config/database.php');
        $filesystem->copy($root.'/config/session.php', $base.'/config/session.php');
        $filesystem->copy($root.'/config/cache.php', $base.'/config/cache.php');
        $filesystem->copy($root.'/config/app.php', $base.'/config/app.php');
        $filesystem->copy($root.'/config/queue.php', $base.'/config/queue.php');
        foreach ($files as $name => $contents) {
            $filesystem->put($base.'/'.$name, $contents);
        }

        $script = <<<'SCRIPT'
require $argv[1];
try {
    $app = new \App\common\Foundation\SiteApplication($argv[2]);
    $app->dontMergeFrameworkConfiguration();
    $app->bootstrapWith([
        \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables::class,
        \Illuminate\Foundation\Bootstrap\LoadConfiguration::class,
    ]);
    echo json_encode([
        'file' => $app->environmentFile(),
        'profile' => $app->siteProfile()?->value,
        'environment' => $app['config']->get('app.env'),
        'debug' => $app['config']->get('app.debug'),
        'cached' => $app->configurationIsCached(),
        'database' => $app['config']->get('database.connections.pgsql.database'),
        'connections' => array_keys($app['config']->get('database.connections', [])),
        'redis_prefix' => $app['config']->get('database.redis.options.prefix'),
        'redis_default' => (int) $app['config']->get('database.redis.default.database'),
        'redis_cache' => (int) $app['config']->get('database.redis.cache.database'),
        'session_store' => $app['config']->get('session.store'),
        'session_driver' => $app['config']->get('session.driver'),
        'session_encrypt' => $app['config']->get('session.encrypt'),
        'cache_store' => $app['config']->get('cache.default'),
        'cache_prefix' => $app['config']->get('cache.prefix'),
        'cache_connection' => $app['config']->get('cache.stores.redis.connection'),
        'cache_lock_connection' => $app['config']->get('cache.stores.redis.lock_connection'),
        'queue_default' => $app['config']->get('queue.default'),
        'queue_name' => $app['config']->get('queue.connections.redis.queue'),
        'queue_after_commit' => $app['config']->get('queue.connections.redis.after_commit'),
        'cache' => basename($app->getCachedConfigPath()),
        'routes' => basename($app->getCachedRoutesPath()),
        'events' => basename($app->getCachedEventsPath()),
        'services' => basename($app->getCachedServicesPath()),
        'packages' => basename($app->getCachedPackagesPath()),
    ], JSON_THROW_ON_ERROR);
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage());
    exit(1);
}
SCRIPT;
        $process = new Process(
            [PHP_BINARY, '-r', $script, '--', $root.'/vendor/autoload.php', $base, ...$arguments],
            $root,
            array_replace([
                'HEJI_SITE_PROFILE' => $profile,
                'APP_ENV' => false,
                'APP_DEBUG' => false,
                'APP_KEY' => false,
                'APP_PREVIOUS_KEYS' => false,
                'APP_URL' => false,
                'SESSION_COOKIE' => false,
                'SESSION_DOMAIN' => false,
                'SESSION_PATH' => false,
                'SESSION_SECURE_COOKIE' => false,
                'SESSION_HTTP_ONLY' => false,
                'SESSION_SAME_SITE' => false,
                'SESSION_PARTITIONED_COOKIE' => false,
                'APP_RUNNING_IN_CONSOLE' => false,
                'APP_CONFIG_CACHE' => false,
                'APP_ROUTES_CACHE' => false,
                'APP_EVENTS_CACHE' => false,
                'APP_SERVICES_CACHE' => false,
                'APP_PACKAGES_CACHE' => false,
                'SESSION_DRIVER' => false,
                'SESSION_STORE' => false,
                'SESSION_CONNECTION' => false,
                'SESSION_LIFETIME' => false,
                'SESSION_ENCRYPT' => false,
                'QUEUE_CONNECTION' => false,
                'REDIS_QUEUE_CONNECTION' => false,
                'REDIS_QUEUE' => false,
                'REDIS_QUEUE_RETRY_AFTER' => false,
                'QUEUE_FAILED_DRIVER' => false,
                'CACHE_STORE' => false,
                'CACHE_PREFIX' => false,
                'REDIS_CACHE_CONNECTION' => false,
                'REDIS_CACHE_LOCK_CONNECTION' => false,
                'DB_CONNECTION' => false,
                'DB_HOST' => false,
                'DB_PORT' => false,
                'DB_DATABASE' => false,
                'DB_USERNAME' => false,
                'DB_PASSWORD' => false,
                'DB_URL' => false,
                'REDIS_CLIENT' => false,
                'REDIS_CLUSTER' => false,
                'REDIS_PREFIX' => false,
                'REDIS_PERSISTENT' => false,
                'REDIS_URL' => false,
                'REDIS_HOST' => false,
                'REDIS_PORT' => false,
                'REDIS_USERNAME' => false,
                'REDIS_PASSWORD' => false,
                'REDIS_DB' => false,
                'REDIS_CACHE_DB' => false,
                'REDIS_MAX_RETRIES' => false,
                'REDIS_BACKOFF_ALGORITHM' => false,
                'REDIS_BACKOFF_BASE' => false,
                'REDIS_BACKOFF_CAP' => false,
            ], $overrides),
        );
        $process->run();

        return $process;
    } finally {
        $filesystem->deleteDirectory($base);
    }
}

function hejiSiteDatabaseFixture(string $profile): string
{
    $identity = 'heji_'.str_replace('.', '_', $profile);

    return "DB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\nDB_PORT=5432\nDB_DATABASE={$identity}\nDB_USERNAME={$identity}\nDB_PASSWORD=fixture-only\nDB_URL=\n";
}

function hejiSiteRedisFixture(string $profile): array
{
    $identity = 'heji_'.str_replace('.', '_', $profile);
    $database = match ($profile) {
        'shop' => 0,
        'shop.dev' => 2,
        'stock' => 4,
        'stock.dev' => 6,
        'recipe' => 8,
        'recipe.dev' => 10,
    };
    $connection = [
        'url' => null, 'host' => '127.0.0.1', 'port' => '6379',
        'username' => $identity, 'password' => 'fixture-redis-password-only-0123456789',
    ];

    return [
        'client' => 'phpredis',
        'options' => ['cluster' => 'redis', 'prefix' => $identity.':', 'persistent' => false],
        'default' => $connection + ['database' => $database],
        'cache' => $connection + ['database' => $database + 1],
    ];
}

function hejiSiteRedisDotenv(string $profile): string
{
    $redis = hejiSiteRedisFixture($profile);

    return "REDIS_CLIENT=phpredis\nREDIS_CLUSTER=redis\nREDIS_HOST=127.0.0.1\nREDIS_PORT=6379\nREDIS_URL=null\nREDIS_PERSISTENT=false\n"
        ."REDIS_USERNAME={$redis['default']['username']}\nREDIS_PASSWORD={$redis['default']['password']}\n"
        ."REDIS_PREFIX={$redis['options']['prefix']}\nREDIS_DB={$redis['default']['database']}\nREDIS_CACHE_DB={$redis['cache']['database']}\n";
}

function hejiSiteCookieKeyFixture(string $profile): string
{
    return 'base64:'.base64_encode(hash('sha256', 'fixture-only-'.$profile, true));
}

function hejiSiteSessionDotenv(string $profile): string
{
    $cookie = 'heji_'.str_replace('.', '_', $profile).'_session';
    $key = hejiSiteCookieKeyFixture($profile);

    return "SESSION_DRIVER=redis\nSESSION_STORE=redis_session\nSESSION_CONNECTION=default\nSESSION_LIFETIME=120\nSESSION_ENCRYPT=true\n"
        ."SESSION_COOKIE={$cookie}\nSESSION_DOMAIN=null\nSESSION_PATH=/\nSESSION_SECURE_COOKIE=true\nSESSION_HTTP_ONLY=true\nSESSION_SAME_SITE=lax\nSESSION_PARTITIONED_COOKIE=false\n"
        ."APP_KEY={$key}\nAPP_PREVIOUS_KEYS=\nAPP_URL=https://example.invalid\n"
        ."CACHE_STORE=redis\nCACHE_PREFIX=cache:\nREDIS_CACHE_CONNECTION=cache\nREDIS_CACHE_LOCK_CONNECTION=cache\n";
}

function hejiSiteSessionFixture(string $profile): array
{
    return [
        'driver' => 'redis', 'store' => 'redis_session', 'connection' => 'default',
        'lifetime' => 120, 'encrypt' => true, 'serialization' => 'json',
        'cookie' => 'heji_'.str_replace('.', '_', $profile).'_session', 'domain' => null,
        'path' => '/', 'secure' => true, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false,
    ];
}

function hejiSiteSessionCacheFixture(): array
{
    return [
        'default' => 'redis',
        'prefix' => 'cache:',
        'serializable_classes' => false,
        'stores' => [
            'redis' => [
                'driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'cache',
            ],
            'redis_session' => [
                'driver' => 'redis', 'connection' => 'default',
                'lock_connection' => 'default', 'prefix' => 'session:',
            ],
        ],
    ];
}

function hejiSiteQueueDotenv(string $profile): string
{
    $identity = 'heji_'.str_replace('.', '_', $profile);

    return "QUEUE_CONNECTION=redis\nREDIS_QUEUE_CONNECTION=default\nREDIS_QUEUE={$identity}\nREDIS_QUEUE_RETRY_AFTER=90\nQUEUE_FAILED_DRIVER=database-uuids\n";
}

function hejiSiteQueueFixture(string $profile): array
{
    return [
        'default' => 'redis',
        'connections' => [
            'redis' => [
                'driver' => 'redis', 'connection' => 'default',
                'queue' => 'heji_'.str_replace('.', '_', $profile),
                'retry_after' => 90, 'block_for' => null, 'after_commit' => true,
            ],
        ],
        'failed' => ['driver' => 'database-uuids', 'database' => 'pgsql', 'table' => 'failed_jobs'],
        'batching' => ['database' => 'pgsql', 'table' => 'job_batches'],
    ];
}

it('bootstraps each site from exactly its selected dotenv file', function (string $profile, string $environment, bool $debug) {
    $process = hejiProfileBootstrap($profile, [
        '.env' => "APP_ENV=testing\nAPP_DEBUG=false\n",
        '.env.'.$profile => 'APP_ENV='.$environment."\nAPP_DEBUG=".($debug ? 'true' : 'false')."\n".hejiSiteDatabaseFixture($profile).hejiSiteRedisDotenv($profile).hejiSiteSessionDotenv($profile).hejiSiteQueueDotenv($profile),
    ], ['APP_CONFIG_CACHE' => 'bootstrap/cache/unsafe.php']);

    expect($process->getExitCode())->toBe(0);
    $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

    expect($result)->toMatchArray([
        'file' => '.env.'.$profile,
        'profile' => $profile,
        'environment' => $environment,
        'debug' => $debug,
        'cached' => false,
        'cache' => $profile.'-config.php',
        'database' => 'heji_'.str_replace('.', '_', $profile),
        'connections' => ['pgsql'],
        'redis_prefix' => hejiSiteRedisFixture($profile)['options']['prefix'],
        'redis_default' => hejiSiteRedisFixture($profile)['default']['database'],
        'redis_cache' => hejiSiteRedisFixture($profile)['cache']['database'],
        'session_store' => 'redis_session',
        'session_driver' => 'redis',
        'session_encrypt' => true,
        'cache_store' => 'redis',
        'cache_prefix' => 'cache:',
        'cache_connection' => 'cache',
        'cache_lock_connection' => 'cache',
        'queue_default' => 'redis',
        'queue_name' => 'heji_'.str_replace('.', '_', $profile),
        'queue_after_commit' => true,
        'routes' => $profile.'-routes-v7.php',
        'events' => $profile.'-events.php',
        'services' => $profile.'-services.php',
        'packages' => $profile.'-packages.php',
    ]);
})->with([
    ['shop', 'production', false],
    ['shop.dev', 'local', true],
    ['stock', 'production', false],
    ['stock.dev', 'local', true],
    ['recipe', 'production', false],
    ['recipe.dev', 'local', true],
]);

it('preserves the native testing environment without a site selector', function () {
    $process = hejiProfileBootstrap(false, [
        '.env.testing' => "APP_ENV=testing\nAPP_DEBUG=true\nQUEUE_CONNECTION=sync\n",
    ], ['APP_ENV' => 'testing', 'HTTP_HEJI_SITE_PROFILE' => 'shop']);

    expect($process->getExitCode())->toBe(0);
    expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toMatchArray([
        'file' => '.env.testing', 'profile' => null, 'environment' => 'testing', 'cache' => 'config.php',
        'queue_default' => 'sync',
    ]);
});

it('preserves the native default dotenv file', function () {
    $process = hejiProfileBootstrap(false, ['.env' => "APP_ENV=local\nAPP_DEBUG=true\n"]);

    expect($process->getExitCode())->toBe(0);
    expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toMatchArray([
        'file' => '.env', 'profile' => null, 'environment' => 'local',
    ]);
});

it('rejects unsafe bootstrap attempts before providers are loaded', function (string|false $profile, array $files, array $environment, array $arguments, string $error) {
    $process = hejiProfileBootstrap($profile, $files, $environment, $arguments);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain($error);
})->with([
    ['../shop', [], [], [], 'Invalid HEJI_SITE_PROFILE'],
    ['shop', ['.env' => "APP_ENV=production\n"], [], [], 'missing or unreadable'],
    ['shop', ['.env.shop' => "APP_ENV=production\nAPP_DEBUG=true\n"], [], [], 'configuration mismatch'],
    ['shop.dev', ['.env.shop.dev' => "APP_ENV=production\nAPP_DEBUG=false\n"], [], [], 'configuration mismatch'],
    ['shop', ['.env.shop' => "APP_ENV=production\n"], ['APP_ENV' => 'testing'], [], 'configuration mismatch'],
    ['shop', ['.env.shop' => "APP_ENV=production\n", '.env.shop.production' => "APP_ENV=production\n"], ['APP_ENV' => 'production'], [], 'Unexpected site environment file'],
    ['shop', ['.env.shop' => "APP_ENV=production\n"], [], ['--env=testing'], 'without --env'],
    [false, ['.env.shop' => "APP_ENV=production\n"], [], ['--env=shop'], 'using HEJI_SITE_PROFILE'],
    [false, [], ['APP_ENV' => 'stock'], [], 'using HEJI_SITE_PROFILE'],
]);

it('accepts only a matching profile cache and ignores the default config cache', function () {
    $files = [
        '.env.shop' => "APP_ENV=production\nAPP_DEBUG=false\n",
        'bootstrap/cache/config.php' => '<?php throw new RuntimeException("Default cache must not be loaded");',
        'bootstrap/cache/shop-config.php' => '<?php return '.var_export([
            'app' => [
                'env' => 'production', 'debug' => false, 'timezone' => 'UTC',
                'url' => 'https://example.invalid', 'cipher' => 'AES-256-CBC',
                'key' => hejiSiteCookieKeyFixture('shop'), 'previous_keys' => [],
            ],
            'heji' => ['profile' => 'shop'],
            'session' => hejiSiteSessionFixture('shop'),
            'cache' => hejiSiteSessionCacheFixture(),
            'queue' => hejiSiteQueueFixture('shop'),
            'database' => [
                'default' => 'pgsql',
                'connections' => [
                    'pgsql' => [
                        'driver' => 'pgsql', 'database' => 'heji_shop', 'username' => 'heji_shop',
                        'password' => 'fixture-only', 'host' => '127.0.0.1', 'port' => '5432',
                    ],
                    'sqlite' => ['driver' => 'sqlite'],
                ],
                'redis' => hejiSiteRedisFixture('shop'),
            ],
        ], true).';',
    ];
    $process = hejiProfileBootstrap('shop', $files);

    expect($process->getExitCode())->toBe(0);
    expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toMatchArray([
        'file' => '.env.shop', 'profile' => 'shop', 'cached' => true,
    ]);

    $validCache = $files['bootstrap/cache/shop-config.php'];
    $files['bootstrap/cache/shop-config.php'] = str_replace("'session:'", "'unsafe:'", $validCache);
    $process = hejiProfileBootstrap('shop', $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site session configuration mismatch');

    $files['bootstrap/cache/shop-config.php'] = str_replace("'heji_shop_session'", "'heji_stock_session'", $validCache);
    $process = hejiProfileBootstrap('shop', $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site cookie configuration mismatch');

    $files['bootstrap/cache/shop-config.php'] = str_replace(hejiSiteCookieKeyFixture('shop'), 'invalid-key', $validCache);
    $process = hejiProfileBootstrap('shop', $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site cookie configuration mismatch');

    $files['bootstrap/cache/shop-config.php'] = str_replace("'cache:'", "'unsafe:'", $validCache);
    $process = hejiProfileBootstrap('shop', $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site cache configuration mismatch');

    $files['bootstrap/cache/shop-config.php'] = str_replace("'after_commit' => true", "'after_commit' => false", $validCache);
    $process = hejiProfileBootstrap('shop', $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site queue configuration mismatch');

    $files['bootstrap/cache/shop-config.php'] = str_replace("'shop'", "'stock'", $validCache);
    $process = hejiProfileBootstrap('shop', $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('configuration mismatch');

    $files['bootstrap/cache/config.php'] = $files['bootstrap/cache/shop-config.php'];
    $process = hejiProfileBootstrap(false, $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('cannot be used without a profile');
});

it('rejects a selected site with missing or overridden SQL settings', function (array $overrides) {
    $process = hejiProfileBootstrap('shop.dev', [
        '.env.shop.dev' => "APP_ENV=local\nAPP_DEBUG=true\n".hejiSiteDatabaseFixture('shop.dev'),
    ], $overrides);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site database configuration mismatch');
})->with([
    'production database' => [['DB_DATABASE' => 'heji_shop']],
    'other site' => [['DB_DATABASE' => 'heji_stock_dev']],
    'wrong account' => [['DB_USERNAME' => 'postgres']],
    'alternate driver' => [['DB_CONNECTION' => 'sqlite']],
    'connection URL' => [['DB_URL' => 'postgresql://example.invalid/other']],
    'blank password' => [['DB_PASSWORD' => '']],
]);

it('rejects a selected site with an incomplete dotenv database configuration', function () {
    $process = hejiProfileBootstrap('shop', [
        '.env.shop' => "APP_ENV=production\nAPP_DEBUG=false\n",
    ]);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site database configuration mismatch');
});

it('rejects cross-site SQL settings even in a matching configuration cache', function () {
    $process = hejiProfileBootstrap('shop', [
        '.env.shop' => "APP_ENV=production\nAPP_DEBUG=false\n".hejiSiteDatabaseFixture('shop'),
        'bootstrap/cache/shop-config.php' => '<?php return '.var_export([
            'app' => [
                'env' => 'production', 'debug' => false, 'timezone' => 'UTC',
                'url' => 'https://example.invalid', 'cipher' => 'AES-256-CBC',
                'key' => hejiSiteCookieKeyFixture('shop'), 'previous_keys' => [],
            ],
            'heji' => ['profile' => 'shop'],
            'database' => [
                'default' => 'pgsql',
                'connections' => ['pgsql' => [
                    'driver' => 'pgsql', 'database' => 'heji_stock', 'username' => 'heji_stock',
                    'password' => 'fixture-only', 'host' => '127.0.0.1', 'port' => 5432,
                ]],
            ],
        ], true).';',
    ]);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site database configuration mismatch');
});

it('rejects a selected site with missing Redis settings', function () {
    $process = hejiProfileBootstrap('shop', [
        '.env.shop' => "APP_ENV=production\nAPP_DEBUG=false\n".hejiSiteDatabaseFixture('shop'),
    ]);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site Redis configuration mismatch');
});

it('rejects unsafe Redis environment overrides before providers load', function (array $overrides) {
    $process = hejiProfileBootstrap('shop.dev', [
        '.env.shop.dev' => "APP_ENV=local\nAPP_DEBUG=true\n".hejiSiteDatabaseFixture('shop.dev').hejiSiteRedisDotenv('shop.dev'),
    ], $overrides);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site Redis configuration mismatch');
})->with([
    'wrong username' => [['REDIS_USERNAME' => 'heji_admin']],
    'wrong prefix' => [['REDIS_PREFIX' => 'heji_shop:']],
    'wrong database' => [['REDIS_DB' => '0']],
    'wrong cache database' => [['REDIS_CACHE_DB' => '1']],
    'URL override' => [['REDIS_URL' => 'redis://example.invalid:6379/0']],
    'remote server' => [['REDIS_HOST' => 'example.invalid']],
    'persistent connections' => [['REDIS_PERSISTENT' => 'true']],
    'short password' => [['REDIS_PASSWORD' => 'short']],
    'SQL password reuse' => [['REDIS_PASSWORD' => str_repeat('x', 32), 'DB_PASSWORD' => str_repeat('x', 32)]],
]);

it('rejects wrong Redis settings in an otherwise matching site cache', function () {
    $redis = hejiSiteRedisFixture('shop');
    $redis['cache']['database'] = 3;
    $process = hejiProfileBootstrap('shop', [
        '.env.shop' => "APP_ENV=production\nAPP_DEBUG=false\n".hejiSiteDatabaseFixture('shop').hejiSiteRedisDotenv('shop'),
        'bootstrap/cache/shop-config.php' => '<?php return '.var_export([
            'app' => [
                'env' => 'production', 'debug' => false, 'timezone' => 'UTC',
                'url' => 'https://example.invalid', 'cipher' => 'AES-256-CBC',
                'key' => hejiSiteCookieKeyFixture('shop'), 'previous_keys' => [],
            ],
            'heji' => ['profile' => 'shop'],
            'database' => [
                'default' => 'pgsql',
                'connections' => ['pgsql' => [
                    'driver' => 'pgsql', 'database' => 'heji_shop', 'username' => 'heji_shop',
                    'password' => 'fixture-only', 'host' => '127.0.0.1', 'port' => 5432,
                ]],
                'redis' => $redis,
            ],
        ], true).';',
    ]);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site Redis configuration mismatch');
});

it('rejects unsafe Session environment overrides before providers load', function (array $overrides) {
    $process = hejiProfileBootstrap('shop.dev', [
        '.env.shop.dev' => "APP_ENV=local\nAPP_DEBUG=true\n".hejiSiteDatabaseFixture('shop.dev').hejiSiteRedisDotenv('shop.dev').hejiSiteSessionDotenv('shop.dev').hejiSiteQueueDotenv('shop.dev'),
    ], $overrides);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site session configuration mismatch');
})->with([
    'alternate driver' => [['SESSION_DRIVER' => 'array']],
    'ordinary cache store' => [['SESSION_STORE' => 'redis']],
    'wrong connection' => [['SESSION_CONNECTION' => 'cache']],
    'wrong lifetime' => [['SESSION_LIFETIME' => '60']],
    'unencrypted session' => [['SESSION_ENCRYPT' => 'false']],
    'session store as default cache' => [['CACHE_STORE' => 'redis_session']],
]);

it('rejects unsafe Cookie and encryption environment overrides before providers load', function (array $overrides) {
    $process = hejiProfileBootstrap('shop.dev', [
        '.env.shop.dev' => "APP_ENV=local\nAPP_DEBUG=true\n".hejiSiteDatabaseFixture('shop.dev').hejiSiteRedisDotenv('shop.dev').hejiSiteSessionDotenv('shop.dev').hejiSiteQueueDotenv('shop.dev'),
    ], $overrides);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site cookie configuration mismatch');
})->with([
    'cross-site cookie' => [['SESSION_COOKIE' => 'heji_stock_session']],
    'domain cookie' => [['SESSION_DOMAIN' => '.example.invalid']],
    'wrong path' => [['SESSION_PATH' => '/admin']],
    'insecure cookie' => [['SESSION_SECURE_COOKIE' => 'false']],
    'script-accessible cookie' => [['SESSION_HTTP_ONLY' => 'false']],
    'wrong SameSite' => [['SESSION_SAME_SITE' => 'none']],
    'partitioned cookie' => [['SESSION_PARTITIONED_COOKIE' => 'true']],
    'empty application key' => [['APP_KEY' => '']],
    'previous key' => [['APP_PREVIOUS_KEYS' => 'base64:'.base64_encode(str_repeat('x', 32))]],
    'HTTP application URL' => [['APP_URL' => 'http://example.invalid']],
]);

it('rejects unsafe Cache environment overrides before providers load', function (array $overrides) {
    $process = hejiProfileBootstrap('shop.dev', [
        '.env.shop.dev' => "APP_ENV=local\nAPP_DEBUG=true\n".hejiSiteDatabaseFixture('shop.dev').hejiSiteRedisDotenv('shop.dev').hejiSiteSessionDotenv('shop.dev').hejiSiteQueueDotenv('shop.dev'),
    ], $overrides);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site cache configuration mismatch');
})->with([
    'array default store' => [['CACHE_STORE' => 'array']],
    'database default store' => [['CACHE_STORE' => 'database']],
    'old cache prefix' => [['CACHE_PREFIX' => 'heji_shop_dev_cache_']],
    'session database' => [['REDIS_CACHE_CONNECTION' => 'default']],
    'lock on session database' => [['REDIS_CACHE_LOCK_CONNECTION' => 'default']],
]);

it('rejects unsafe Queue environment overrides before providers load', function (array $overrides) {
    $process = hejiProfileBootstrap('shop.dev', [
        '.env.shop.dev' => "APP_ENV=local\nAPP_DEBUG=true\n".hejiSiteDatabaseFixture('shop.dev').hejiSiteRedisDotenv('shop.dev').hejiSiteSessionDotenv('shop.dev').hejiSiteQueueDotenv('shop.dev'),
    ], $overrides);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('Site queue configuration mismatch');
})->with([
    'sync driver' => [['QUEUE_CONNECTION' => 'sync']],
    'database driver' => [['QUEUE_CONNECTION' => 'database']],
    'cache connection' => [['REDIS_QUEUE_CONNECTION' => 'cache']],
    'production queue' => [['REDIS_QUEUE' => 'heji_shop']],
    'foreign queue' => [['REDIS_QUEUE' => 'heji_stock_dev']],
    'short retry interval' => [['REDIS_QUEUE_RETRY_AFTER' => '60']],
    'long retry interval' => [['REDIS_QUEUE_RETRY_AFTER' => '120']],
    'disabled failed jobs' => [['QUEUE_FAILED_DRIVER' => 'null']],
]);
