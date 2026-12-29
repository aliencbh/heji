<?php

declare(strict_types=1);

use App\common\Foundation\SiteDatabaseGuard;
use App\common\Foundation\SiteProfile;
use App\common\Foundation\SiteRedisGuard;

/*
 * Standalone, offline regression tests. No Laravel providers, real credentials,
 * database, Redis, or Docker socket are accessed.
 * --verify-original checks the GitHub baseline before replacing local files.
 */
function fingerprint(string $path): string
{
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('Cannot read source.');
    }

    $context = hash_init('sha256');
    foreach (token_get_all(str_replace("\r\n", "\n", $source)) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_WHITESPACE) {
                continue;
            }
            $kind = token_name($token[0]);
            $value = $token[0] === T_OPEN_TAG ? rtrim($token[1]) : $token[1];
        } else {
            $kind = 'CHAR';
            $value = $token;
        }
        hash_update($context, json_encode([$kind, $value], JSON_THROW_ON_ERROR)."\n");
    }

    return hash_final($context);
}

if (($argv[1] ?? null) === '--verify-original') {
    $root = $argv[2] ?? '';
    $expected = [
        'SiteDatabaseGuard.php' => '1af684409b0903871ca514ef28123e747c104cb2264aa00879434514b1160e0c',
        'SiteRedisGuard.php' => '11d39db6e74868605c8e0629c5d01de2dc1267fd031d189d63c496d276cdef4f',
    ];
    foreach ($expected as $name => $hash) {
        $path = $root.'/app/common/Foundation/'.$name;
        if (! is_file($path) || ! hash_equals($hash, fingerprint($path))) {
            fwrite(STDERR, "BASELINE_MISMATCH: {$name}\n");
            exit(1);
        }
        echo "BASELINE_OK: {$name}\n";
    }
    exit(0);
}

if ($argc !== 1) {
    fwrite(STDERR, "Invalid test arguments.\n");
    exit(2);
}

$root = dirname(__DIR__, 3);
require $root.'/app/common/Foundation/SiteProfile.php';
require $root.'/app/common/Foundation/SiteDatabaseGuard.php';
require $root.'/app/common/Foundation/SiteRedisGuard.php';

$count = 0;

function check(string $label, callable $action, ?string $expectedError = null): void
{
    global $count;
    try {
        $action();
    } catch (RuntimeException $error) {
        if ($expectedError !== null && str_starts_with($error->getMessage(), $expectedError)) {
            $count++;

            return;
        }
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    } catch (Throwable) {
        fwrite(STDERR, "FAIL: {$label} (unexpected exception)\n");
        exit(1);
    }
    if ($expectedError !== null) {
        fwrite(STDERR, "FAIL: {$label} (unexpected acceptance)\n");
        exit(1);
    }
    $count++;
}

function equal(mixed $actual, mixed $expected): void
{
    if ($actual !== $expected) {
        throw new LogicException('Unexpected test result.');
    }
}

function databaseFixture(string $identity, bool $docker): array
{
    return [
        'driver' => 'pgsql',
        'url' => null,
        'host' => $docker ? 'postgresql' : '127.0.0.1',
        'port' => $docker ? '5432' : '5433',
        'database' => $identity,
        'username' => $identity,
        'password' => 'test-only-sql-password',
        'charset' => 'utf8',
        'prefix' => '',
        'prefix_indexes' => true,
        'search_path' => 'public',
        'sslmode' => 'prefer',
    ];
}

function redisFixture(string $identity, int $index, bool $docker, bool $development = false): array
{
    $connection = [
        'url' => null,
        'host' => $docker ? ($development ? 'redis-dev' : 'redis') : '127.0.0.1',
        'username' => $identity,
        'password' => str_repeat('r', 40),
        'port' => '6379',
        'database' => (string) $index,
        'max_retries' => 3,
        'backoff_algorithm' => 'decorrelated_jitter',
        'backoff_base' => 100,
        'backoff_cap' => 1000,
    ];

    return [
        'client' => 'phpredis',
        'options' => ['cluster' => 'redis', 'prefix' => $identity.':', 'persistent' => false],
        'default' => $connection,
        'cache' => array_replace($connection, ['database' => (string) ($index + 1)]),
    ];
}

$previousMode = getenv('HEJI_DOCKER_NETWORK', true);
$dbError = 'Site database configuration mismatch.';
$redisError = 'Site Redis configuration mismatch.';
$modeError = 'Invalid HEJI_DOCKER_NETWORK.';
$mapping = [
    'shop' => ['heji_shop', 0],
    'shop.dev' => ['heji_shop_dev', 2],
    'stock' => ['heji_stock', 4],
    'stock.dev' => ['heji_stock_dev', 6],
    'recipe' => ['heji_recipe', 8],
    'recipe.dev' => ['heji_recipe_dev', 10],
];

try {
    foreach ($mapping as $name => [$identity, $index]) {
        $profile = SiteProfile::from($name);
        check("$name SQL identity", fn () => equal(SiteDatabaseGuard::expectedIdentity($profile), $identity));
        check("$name Redis index", fn () => equal(SiteRedisGuard::expectedDatabase($profile), $index));

        foreach ([null, '0', '1'] as $mode) {
            putenv($mode === null ? 'HEJI_DOCKER_NETWORK' : 'HEJI_DOCKER_NETWORK='.$mode);
            $docker = $mode === '1';
            $db = databaseFixture($identity, $docker);
            $redis = redisFixture($identity, $index, $docker, $profile->isDevelopment());
            $password = $db['password'];
            $tag = "$name/".($mode ?? 'unset');

            check("$tag valid SQL", fn () => SiteDatabaseGuard::assertSafe($profile, 'pgsql', $db));
            check("$tag valid Redis", fn () => SiteRedisGuard::assertSafe($profile, $redis, $password));
            check("$tag integer SQL port", fn () => SiteDatabaseGuard::assertSafe(
                $profile, 'pgsql', array_replace($db, ['port' => (int) $db['port']])
            ));
            check("$tag wrong SQL port", fn () => SiteDatabaseGuard::assertSafe(
                $profile, 'pgsql', array_replace($db, ['port' => $docker ? 5433 : 5432])
            ), $dbError);
            check("$tag wrong Redis host", function () use ($profile, $redis, $password, $docker): void {
                $redis['cache']['host'] = $docker ? '127.0.0.1' : 'redis';
                SiteRedisGuard::assertSafe($profile, $redis, $password);
            }, $redisError);
            check("$tag cross-site SQL", fn () => SiteDatabaseGuard::assertSafe(
                $profile, 'pgsql', array_replace($db, ['database' => $identity.'_other'])
            ), $dbError);
            check("$tag cross-site SQL role", fn () => SiteDatabaseGuard::assertSafe(
                $profile, 'pgsql', array_replace($db, ['username' => 'postgres'])
            ), $dbError);
            check("$tag cross-site Redis", function () use ($profile, $redis, $password): void {
                $redis['default']['database'] = 15;
                SiteRedisGuard::assertSafe($profile, $redis, $password);
            }, $redisError);
            check("$tag cross-site Redis role", function () use ($profile, $redis, $password): void {
                $redis['default']['username'] = 'default';
                SiteRedisGuard::assertSafe($profile, $redis, $password);
            }, $redisError);

            if ($docker) {
                check("$tag rejects opposite Redis environment", function () use ($profile, $redis, $password): void {
                    $otherHost = $profile->isDevelopment() ? 'redis' : 'redis-dev';
                    $redis['default']['host'] = $otherHost;
                    $redis['cache']['host'] = $otherHost;
                    SiteRedisGuard::assertSafe($profile, $redis, $password);
                }, $redisError);
                foreach (['127.0.0.1', 'localhost', 'host.docker.internal', 'other', 'POSTGRESQL'] as $host) {
                    check("$tag reject SQL host $host", fn () => SiteDatabaseGuard::assertSafe(
                        $profile, 'pgsql', array_replace($db, ['host' => $host])
                    ), $dbError);
                }
            }
        }
        echo "PASS: $name endpoint and identity tests\n";
    }

    $profile = SiteProfile::Shop;
    putenv('HEJI_DOCKER_NETWORK=1');
    $db = databaseFixture('heji_shop', true);
    $redis = redisFixture('heji_shop', 0, true);
    $password = $db['password'];

    foreach ([
        ['driver' => 'mysql'], ['url' => 'pgsql://example'], ['read' => []],
        ['charset' => 'latin1'], ['search_path' => 'other'], ['prefix' => 'other'],
        ['sslmode' => 'invalid'], ['options' => [1]], ['password' => ' '],
        ['host' => null], ['host' => 'postgresql,other'], ['port' => '5432x'],
        ['port' => 5432.0], ['port' => true],
    ] as $change) {
        check('SQL rejects '.array_key_first($change), fn () => SiteDatabaseGuard::assertSafe(
            $profile, 'pgsql', array_replace($db, $change)
        ), $dbError);
    }
    check('SQL rejects default driver', fn () => SiteDatabaseGuard::assertSafe($profile, 'sqlite', $db), $dbError);
    check('SQL rejects non-array', fn () => SiteDatabaseGuard::assertSafe($profile, 'pgsql', null), $dbError);

    foreach ([
        ['url' => 'redis://example'], ['host' => 'other'], ['port' => 6380],
        ['username' => 'default'], ['password' => 'short'],
        ['password' => str_repeat(' ', 40)], ['password' => str_repeat('x', 40)."\0"],
        ['password' => str_repeat('x', 40)], ['max_retries' => 11],
        ['max_retries' => -1], ['max_retries' => true], ['max_retries' => '3x'],
        ['backoff_base' => 0], ['backoff_cap' => 60001],
        ['backoff_base' => 2000, 'backoff_cap' => 1000],
        ['backoff_algorithm' => 'invalid'], ['extra' => true],
    ] as $change) {
        check('Redis rejects '.array_key_first($change), function () use ($profile, $redis, $password, $change): void {
            $redis['default'] = array_replace($redis['default'], $change);
            SiteRedisGuard::assertSafe($profile, $redis, $password);
        }, $redisError);
    }
    check('Redis rejects SQL password reuse', fn () => SiteRedisGuard::assertSafe(
        $profile, $redis, $redis['default']['password']
    ), $redisError);
    foreach ([
        ['client' => 'predis'],
        ['options' => array_replace($redis['options'], ['prefix' => 'heji_stock:'])],
        ['options' => array_replace($redis['options'], ['persistent' => true])],
        ['options' => array_replace($redis['options'], ['cluster' => 'other'])],
        ['options' => array_replace($redis['options'], ['extra' => true])],
        ['other' => []],
    ] as $change) {
        check('Redis rejects '.array_key_first($change), fn () => SiteRedisGuard::assertSafe(
            $profile, array_replace($redis, $change), $password
        ), $redisError);
    }
    check('Redis rejects non-array', fn () => SiteRedisGuard::assertSafe($profile, null, $password), $redisError);
    check('Redis accepts bounded integer retry settings', function () use ($profile, $redis, $password): void {
        $redis['default'] = array_replace($redis['default'], [
            'port' => 6379, 'database' => 0, 'max_retries' => '10',
            'backoff_base' => '1', 'backoff_cap' => '60000',
            'backoff_algorithm' => 'constant',
        ]);
        SiteRedisGuard::assertSafe($profile, $redis, $password);
    });
    foreach (['', 'true', '2', 'docker'] as $invalid) {
        putenv('HEJI_DOCKER_NETWORK='.$invalid);
        check('SQL rejects invalid mode', fn () => SiteDatabaseGuard::assertSafe($profile, 'pgsql', $db), $modeError);
        check('Redis rejects invalid mode', fn () => SiteRedisGuard::assertSafe($profile, $redis, $password), $modeError);
    }

    putenv('HEJI_DOCKER_NETWORK');
    $legacy = databaseFixture('heji_shop', false);
    check('Legacy SQL host policy unchanged', fn () => SiteDatabaseGuard::assertSafe(
        $profile, 'pgsql', array_replace($legacy, ['host' => 'db.internal'])
    ));

    echo "ALL_DOCKER_NETWORK_TESTS_PASSED ($count cases)\n";
} finally {
    putenv($previousMode === false ? 'HEJI_DOCKER_NETWORK' : 'HEJI_DOCKER_NETWORK='.$previousMode);
}
