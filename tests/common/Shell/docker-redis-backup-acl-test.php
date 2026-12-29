<?php

declare(strict_types=1);

/*
 * Isolated Redis ACL contract test. Public synthetic credentials only.
 * The runner starts an empty, network-disabled Redis instance for each group.
 * Do not run against a deployed Redis server.
 */

use Illuminate\Cache\RedisStore;
use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Redis\RedisManager;

function requireCheck(bool $condition, string $label): void
{
    if (! $condition) {
        throw new LogicException($label);
    }

    $GLOBALS['checks']++;
}

function fixturePassword(string $profile): string
{
    return hash('sha256', 'HEJI-ISOLATED-ACL-TEST-ONLY:'.$profile);
}

function openRedis(): Redis
{
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $redis = new Redis;
        try {
            if (@$redis->connect('127.0.0.1', 6379, 0.2)) {
                return $redis;
            }
        } catch (RedisException) {
            // The temporary server may still be starting.
        }
        usleep(100000);
    }

    throw new RuntimeException('REDIS_NOT_READY');
}

function denied(Redis $redis, array $command, string $error, string $label): void
{
    $redis->clearLastError();
    $message = '';
    try {
        $result = @$redis->rawCommand(...$command);
        if ($result === false) {
            $message = (string) $redis->getLastError();
        }
    } catch (RedisException $exception) {
        $message = $exception->getMessage();
    }

    requireCheck(
        str_contains(strtoupper($message), $error)
            || ($error === 'ACL' && str_contains(strtoupper($message), 'NOPERM')),
        $label,
    );
    $redis->clearLastError();
}

function cacheStore(string $profile, int $index): RedisStore
{
    $identity = 'heji_'.str_replace('.', '_', $profile);
    $connection = [
        'host' => '127.0.0.1',
        'port' => 6379,
        'username' => $identity,
        'password' => fixturePassword($profile),
        'database' => $index,
        'timeout' => 2,
        'read_timeout' => 2,
        'persistent' => false,
    ];
    $manager = new RedisManager(new Container, 'phpredis', [
        'options' => ['prefix' => $identity.':', 'cluster' => 'redis', 'persistent' => false],
        'default' => $connection,
        'cache' => array_replace($connection, ['database' => $index + 1]),
    ]);
    $store = new RedisStore($manager, 'cache:', 'cache');
    $store->setLockConnection('cache');

    return $store;
}

$group = $argv[1] ?? '';
$GLOBALS['checks'] = 0;
$stage = 'RUNTIME';

try {
    if ($argc !== 2 || ! in_array($group, ['prod', 'dev'], true)
        || getenv('HEJI_ISOLATED_REDIS_TEST', true) !== '1'
        || ! extension_loaded('redis') || ! function_exists('posix_geteuid')
        || posix_geteuid() === 0) {
        throw new RuntimeException('INVALID_TEST_RUNTIME');
    }

    require '/source/vendor/autoload.php';

    $profiles = [
        'shop' => 0,
        'stock' => 4,
        'recipe' => 8,
        'shop.dev' => 2,
        'stock.dev' => 6,
        'recipe.dev' => 10,
    ];
    $active = array_filter(
        $profiles,
        static fn (string $profile): bool => str_ends_with($profile, '.dev') === ($group === 'dev'),
        ARRAY_FILTER_USE_KEY,
    );

    $stage = 'DEFAULT_USER';
    $guest = openRedis();
    denied($guest, ['PING'], 'NOAUTH', 'unauthenticated PING rejected');
    $guest->close();

    foreach ($profiles as $profile => $index) {
        $stage = 'AUTHENTICATION';
        $identity = 'heji_'.str_replace('.', '_', $profile);
        $raw = openRedis();

        if (! array_key_exists($profile, $active)) {
            denied($raw, ['AUTH', $identity, fixturePassword($profile)], 'WRONGPASS', 'opposite environment account rejected');
            $raw->close();

            continue;
        }

        denied($raw, ['AUTH', $identity, 'invalid-test-password'], 'WRONGPASS', 'incorrect password rejected');
        requireCheck($raw->auth([$identity, fixturePassword($profile)]) === true, 'correct account accepted');
        requireCheck($raw->select($index) === true, 'default DB selected');
        $ownKey = $identity.':acl-probe';
        requireCheck($raw->set($ownKey, 'fixture') === true, 'own key write');
        requireCheck($raw->get($ownKey) === 'fixture', 'own key read');
        requireCheck($raw->del($ownKey) === 1, 'own key delete');

        $stage = 'CROSS_SITE';
        foreach ($active as $other => $otherIndex) {
            if ($other === $profile) {
                continue;
            }
            $otherKey = 'heji_'.str_replace('.', '_', $other).':acl-probe';
            denied($raw, ['GET', $otherKey], 'NOPERM', 'cross-site GET rejected');
            denied($raw, ['SET', $otherKey, 'fixture'], 'NOPERM', 'cross-site SET rejected');
            denied($raw, ['DEL', $otherKey], 'NOPERM', 'cross-site DEL rejected');
            requireCheck($raw->select($otherIndex) === true, 'SELECT is not a security boundary');
            denied($raw, ['GET', $otherKey], 'NOPERM', 'cross-site GET after SELECT rejected');
            denied($raw, ['EVAL', "return redis.call('GET',KEYS[1])", '1', $otherKey], 'NOPERM', 'cross-site declared Lua key rejected');
            denied($raw, ['EVAL', "return redis.call('GET',ARGV[1])", '0', $otherKey], 'ACL', 'cross-site dynamic Lua key rejected');
            requireCheck($raw->select($index) === true, 'restore default DB');
        }

        $stage = 'FORBIDDEN_COMMANDS';
        foreach ([
            ['KEYS', '*'],
            ['SCAN', '0'],
            ['FLUSHDB'],
            ['FLUSHALL'],
            ['CONFIG', 'GET', '*'],
            ['ACL', 'LIST'],
            ['INFO'],
            ['DBSIZE'],
            ['SCRIPT', 'FLUSH'],
            ['PUBLISH', 'acl-probe', 'fixture'],
        ] as $command) {
            denied($raw, $command, 'NOPERM', $command[0].' rejected');
        }

        $stage = 'LARAVEL_CACHE';
        $storeA = cacheStore($profile, $index);
        $storeB = cacheStore($profile, $index);
        $cacheA = new Repository($storeA);
        $cacheB = new Repository($storeB);

        requireCheck($cacheA->put('acl-probe-value', 'fixture', 30), 'Laravel cache put');
        requireCheck($cacheB->get('acl-probe-value') === 'fixture', 'Laravel shared cache get');
        requireCheck($raw->select($index + 1) === true, 'cache DB selected');
        requireCheck($raw->exists($identity.':cache:acl-probe-value') === 1, 'physical key prefix verified');
        requireCheck($cacheA->forget('acl-probe-value'), 'Laravel cache forget');

        requireCheck($cacheA->add('acl-probe-schedule', 1, 30), 'scheduler atomic add');
        requireCheck(! $cacheB->add('acl-probe-schedule', 2, 30), 'duplicate scheduler add rejected');
        requireCheck($cacheA->forget('acl-probe-schedule'), 'scheduler fixture removed');

        $stage = 'LARAVEL_LOCK';
        $manual = $storeA->lock('acl-probe-backup', 30);
        $automatic = $storeB->lock('acl-probe-backup', 30);
        requireCheck($manual->get() === true, 'manual backup lock acquired');
        requireCheck($automatic->get() === false, 'automatic backup blocked');
        requireCheck($automatic->release() === false, 'non-owner release rejected');
        requireCheck($manual->release() === true, 'owner release');
        requireCheck($automatic->get() === true, 'automatic backup lock acquired');
        requireCheck($manual->get() === false, 'manual backup blocked');
        requireCheck($automatic->release() === true, 'automatic lock released');

        $raw->close();
        echo "REDIS_ACL_PROFILE_OK: {$profile}\n";
    }

    echo "REDIS_ACL_GROUP_OK: {$group} ({$GLOBALS['checks']} checks)\n";
} catch (Throwable $exception) {
    // Only our fixed test labels may be printed. Vendor errors can contain data.
    $detail = $exception::class === LogicException::class
        && preg_match('/\A[A-Za-z0-9 _-]{1,100}\z/', $exception->getMessage()) === 1
        ? $exception->getMessage()
        : 'operation failed';
    fwrite(STDERR, "REDIS_ACL_TEST_FAILED: {$stage}: {$detail}\n");
    exit(1);
}
