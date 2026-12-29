<?php

declare(strict_types=1);

use App\common\Foundation\SiteProfile;
use App\common\Providers\SiteRedisQueueServiceProvider;
use App\common\Queue\SiteRedisConnector;
use App\common\Queue\SiteRedisQueue;
use Composer\InstalledVersions;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher as DispatcherContract;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Queue\Jobs\InspectedJob;
use Illuminate\Queue\QueueManager;
use Illuminate\Redis\RedisManager;
use Laravel\Horizon\Events\JobDeleted;
use Laravel\Horizon\Events\JobPending;
use Laravel\Horizon\Events\JobPushed;
use Laravel\Horizon\Events\JobReleased;
use Laravel\Horizon\Events\JobReserved;
use Laravel\Horizon\HorizonServiceProvider;
use Laravel\Horizon\ProvisioningPlan;
use Laravel\Horizon\RedisQueue;

require '/source/vendor/autoload.php';

function check(bool $ok, string $label): void
{
    if (! $ok) {
        throw new LogicException($label);
    }
}

function rejects(callable $callback, string $expected): void
{
    try {
        $callback();
    } catch (LogicException $e) {
        check($e->getMessage() === $expected, 'unexpected rejection');

        return;
    }
    throw new LogicException('expected queue rejection');
}

/** @param list<string> $command */
function deny(Redis $raw, array $command): void
{
    $raw->clearLastError();
    $message = '';
    try {
        $result = @$raw->rawCommand(...$command);
        if ($result === false) {
            $message = (string) $raw->getLastError();
        }
    } catch (RedisException $e) {
        $message = $e->getMessage();
    }
    $upper = strtoupper($message);
    check(str_contains($upper, 'NOPERM') || str_contains($upper, 'ACL FAILURE')
        || str_contains($upper, 'ACL RULES'), 'expected ACL denial');
    $raw->clearLastError();
}

function payload(string $id): string
{
    return json_encode([
        'uuid' => $id,
        'id' => $id,
        'displayName' => 'HejiSyntheticProbe',
        'job' => 'HejiSyntheticProbe@handle',
        'attempts' => 0,
        'createdAt' => 1234567890,
        'data' => [],
    ], JSON_THROW_ON_ERROR);
}

function totals(SiteRedisQueue $queue, int $pending, int $delayed, int $reserved): void
{
    check($queue->totalSize() === $pending + $delayed + $reserved, 'total size');
    check($queue->totalPendingSize() === $pending, 'total pending size');
    check($queue->totalDelayedSize() === $delayed, 'total delayed size');
    check($queue->totalReservedSize() === $reserved, 'total reserved size');

    foreach ([
        [$queue->allPendingJobs(), $queue->pendingJobs(), $pending],
        [$queue->allDelayedJobs(), $queue->delayedJobs(), $delayed],
        [$queue->allReservedJobs(), $queue->reservedJobs(), $reserved],
    ] as [$aggregate, $named, $expected]) {
        check($aggregate->count() === $expected, 'aggregate collection size');
        check($aggregate->all() == $named->all(), 'aggregate equals named collection');
        foreach ($aggregate as $job) {
            check($job instanceof InspectedJob, 'inspected job type');
        }
    }
}

$profiles = ['shop' => 0, 'stock' => 4, 'recipe' => 8,
    'shop.dev' => 2, 'stock.dev' => 6, 'recipe.dev' => 10];
$profile = $argv[1] ?? '';
$stage = 'RUNTIME';

try {
    check($argc === 2 && isset($profiles[$profile])
        && getenv('HEJI_ISOLATED_REDIS_TEST', true) === '1'
        && extension_loaded('redis') && function_exists('posix_geteuid')
        && posix_geteuid() !== 0, 'isolated runtime required');

    foreach ([
        'laravel/framework' => '13.49.0',
        'laravel/horizon' => '5.52.0',
        'laravel/pulse' => '1.12.0',
    ] as $package => $version) {
        check(ltrim((string) InstalledVersions::getPrettyVersion($package), 'v') === $version,
            'installed package version');
    }

    $index = $profiles[$profile];
    $identity = 'heji_'.str_replace('.', '_', $profile);
    $prefix = $identity.':';
    $password = hash('sha256', 'HEJI-ISOLATED-ACL-TEST-ONLY:'.$profile);

    $stage = 'CONNECT';
    $raw = null;
    for ($i = 0; $i < 50; $i++) {
        $client = new Redis;
        try {
            if (@$client->connect('127.0.0.1', 6379, 0.2)) {
                $raw = $client;
                break;
            }
        } catch (RedisException) {
        }
        usleep(100000);
    }
    check($raw instanceof Redis, 'temporary Redis readiness');
    check($raw->auth([$identity, $password]) === true, 'test identity');
    check($raw->select($index) === true, 'test database');

    $connection = [
        'host' => '127.0.0.1', 'port' => 6379, 'username' => $identity,
        'password' => $password, 'database' => $index, 'timeout' => 2,
        'read_timeout' => 3, 'persistent' => false,
    ];
    $container = new Application('/source');
    Application::setInstance($container);
    $queueConfig = [
        'driver' => 'redis',
        'connection' => 'default',
        'queue' => $identity,
        'retry_after' => 90,
        'block_for' => null,
        'after_commit' => true,
    ];
    $horizonConfig = require '/source/config/horizon.php';
    $config = new Config([
        'heji' => ['profile' => $profile],
        'queue' => [
            'default' => 'redis',
            'connections' => ['redis' => $queueConfig],
            'failed' => ['driver' => 'database-uuids', 'database' => 'pgsql', 'table' => 'failed_jobs'],
            'batching' => ['database' => 'pgsql', 'table' => 'job_batches'],
        ],
        'database' => ['redis' => [
            'client' => 'phpredis',
            'options' => ['prefix' => $prefix, 'cluster' => 'redis', 'persistent' => false],
            'default' => $connection,
        ]],
        'horizon' => $horizonConfig,
    ]);
    $container->instance('config', $config);
    $manager = new RedisManager($container, 'phpredis', $config->get('database.redis'));
    $container->instance('redis', $manager);

    $events = new Dispatcher($container);
    $container->instance(DispatcherContract::class, $events);
    $container->instance('events', $events);
    $seen = [];
    foreach ([JobPending::class, JobPushed::class, JobReserved::class,
        JobReleased::class, JobDeleted::class] as $event) {
        $events->listen($event, static function ($instance) use (&$seen): void {
            $seen[] = $instance::class;
        });
    }

    $stage = 'PROVIDER';
    $container->singleton('queue', static fn ($app) => new QueueManager($app));
    // Exercise the exact Horizon connector registration hook without starting
    // the daemon, registering real event listeners, or opening a database.
    $horizonProvider = new HorizonServiceProvider($container);
    $register = new ReflectionMethod($horizonProvider, 'registerQueueConnectors');
    $register->invoke($horizonProvider);
    $providers = require '/source/bootstrap/common/providers.php';
    check(in_array(SiteRedisQueueServiceProvider::class, $providers, true), 'provider listed');
    $provider = new SiteRedisQueueServiceProvider($container);
    $config->set('heji.profile', null);
    $provider->register();
    $provider->boot();
    check($config->get('horizon.defaults') === $horizonConfig['defaults'], 'unselected unchanged');
    $config->set('heji.profile', 'invalid');
    rejects(static fn () => $provider->register(), 'Invalid site queue profile');
    $config->set('heji.profile', $profile);
    $config->set('horizon.environments.local.supervisor-1.queue', ['foreign']);
    rejects(static fn () => $provider->register(), 'Unexpected site Horizon queue configuration');
    $config->set('horizon', $horizonConfig);
    $config->set('horizon.waits', ['redis:default' => 0]);
    rejects(static fn () => $provider->register(), 'Unexpected site Horizon queue configuration');
    $config->set('horizon', $horizonConfig);
    $provider->register();
    $provider->boot();
    $queue = $container->make(QueueManager::class)->connection('redis');
    check($queue instanceof SiteRedisQueue, 'registered site queue');
    check($config->get('horizon.defaults.supervisor-1.queue') === [$identity], 'supervisor queue');
    check($config->get('horizon.waits') === ['redis:'.$identity => 60], 'wait threshold');
    $plan = new ProvisioningPlan('heji-probe', $config->get('horizon.environments'), $config->get('horizon.defaults'));
    foreach (['production', 'local'] as $environment) {
        $options = $plan->optionsFor($environment, 'supervisor-1');
        check($options !== null && $options->queue === $identity && $options->connection === 'redis',
            'resolved supervisor queue');
    }
    $connector = new SiteRedisConnector($manager, SiteProfile::from($profile));
    foreach (array_keys($queueConfig) as $field) {
        $bad = $queueConfig;
        unset($bad[$field]);
        rejects(static fn () => $connector->connect($bad), 'Invalid site Redis queue connection');
        $bad = $queueConfig;
        $bad[$field] = 'invalid';
        rejects(static fn () => $connector->connect($bad), 'Invalid site Redis queue connection');
    }
    rejects(static fn () => $connector->connect($queueConfig + ['extra' => true]),
        'Invalid site Redis queue connection');
    echo "REAL_QUEUE_CONNECTOR_OK: $profile\n";
    echo "HORIZON_SUPERVISOR_QUEUE_OK: $profile\n";

    $stage = 'QUEUE_POLICY';

    check($queue instanceof RedisQueue, 'Horizon inheritance');
    check($queue->getQueue(null) === 'queues:'.$identity, 'default queue identity');
    check($queue->getQueue($identity) === 'queues:'.$identity, 'explicit queue identity');

    $invalid = new SiteRedisQueue($manager, 'default', 'default');
    rejects(static fn () => $invalid->totalSize(), 'Invalid site queue identity');

    $scan = new ReflectionMethod($queue, 'scanQueueKeys');
    rejects(static fn () => $scan->invoke($queue), 'Global queue enumeration prohibited');

    foreach (['default', 'other', $identity.':reserved', '{'.$identity.'}', 'queues:'.$identity] as $name) {
        rejects(static fn () => $queue->getQueue($name), 'Unapproved queue name');
        rejects(static fn () => $queue->size($name), 'Unapproved queue name');
        rejects(static fn () => $queue->pushRaw(payload('rejected'), $name), 'Unapproved queue name');
        rejects(static fn () => $queue->pop($name), 'Unapproved queue name');
    }
    echo "QUEUE_NAME_POLICY_OK: $profile\n";

    $stage = 'AGGREGATES';
    totals($queue, 0, 0, 0);
    $key = $prefix.'queues:'.$identity;
    // Create three different states using synthetic payloads, not real jobs.
    check($queue->pushRaw(payload('pending-a')) === 'pending-a', 'first enqueue');
    check($queue->pushRaw(payload('pending-b')) === 'pending-b', 'second enqueue');
    check($queue->pushRaw(payload('reserved-a')) === 'reserved-a', 'third enqueue');

    $job = $queue->pop();
    check($job !== null && $job->getJobId() === 'pending-a', 'reserve first job');
    $job->release(3600);
    $job = $queue->pop();
    check($job !== null && $job->getJobId() === 'pending-b', 'reserve second job');

    totals($queue, 1, 1, 1);
    check($raw->rawCommand('LLEN', $key) === 1, 'physical pending count');
    check($raw->rawCommand('ZCARD', $key.':delayed') === 1, 'physical delayed count');
    check($raw->rawCommand('ZCARD', $key.':reserved') === 1, 'physical reserved count');

    // A legacy queue under the same account is deliberately outside the policy.
    // Never infer that such data can be deleted in a real deployment.
    $legacy = $prefix.'queues:default';
    check($raw->rawCommand('RPUSH', $legacy, payload('legacy')) === 1, 'legacy fixture');
    totals($queue, 1, 1, 1);
    check($raw->rawCommand('LLEN', $legacy) === 1, 'legacy fixture untouched');
    echo "SEVEN_QUEUE_AGGREGATES_OK: $profile\n";
    echo "LEGACY_QUEUE_EXCLUDED_NOT_DELETED: $profile\n";

    $stage = 'HORIZON_EVENTS';
    $job->delete();
    totals($queue, 1, 1, 0);
    foreach ([JobPending::class, JobPushed::class, JobReserved::class,
        JobReleased::class, JobDeleted::class] as $event) {
        check(in_array($event, $seen, true), 'Horizon lifecycle event missing');
    }
    echo "HORIZON_LIFECYCLE_EVENTS_OK: $profile\n";

    $stage = 'ACL';
    foreach ($profiles as $other => $otherIndex) {
        if ($other === $profile
            || str_ends_with($other, '.dev') !== str_ends_with($profile, '.dev')) {
            continue;
        }
        $foreignIdentity = 'heji_'.str_replace('.', '_', $other);
        $foreign = $foreignIdentity.':queues:'.$foreignIdentity;
        rejects(static fn () => $queue->size($foreignIdentity), 'Unapproved queue name');
        foreach ([$index, $otherIndex] as $db) {
            check($raw->select($db) === true, 'SELECT not a security boundary');
            foreach ([
                ['LRANGE', $foreign, '0', '-1'],
                ['ZRANGE', $foreign.':delayed', '0', '-1'],
                ['ZRANGE', $foreign.':reserved', '0', '-1'],
                ['EVAL', "return redis.call('LRANGE',KEYS[1],0,-1)", '1', $foreign],
                ['EVAL', "return redis.call('ZRANGE',ARGV[1],0,-1)", '0', $foreign.':reserved'],
            ] as $command) {
                deny($raw, $command);
            }
        }
    }
    check($raw->select($index) === true, 'restore fixture DB');
    foreach ([['KEYS', '*'], ['SCAN', '0'], ['FLUSHDB'], ['FLUSHALL'],
        ['CONFIG', 'GET', '*'], ['ACL', 'LIST'], ['INFO'], ['PUBLISH', 'probe', 'x']] as $command) {
        deny($raw, $command);
    }
    echo "AGGREGATE_ACL_ISOLATION_OK: $profile\n";

    $stage = 'FIXTURE_CLEANUP';
    // Remove only the exact synthetic keys in this disposable Redis instance.
    $raw->rawCommand('DEL', $key, $key.':notify', $key.':delayed', $key.':reserved', $legacy);
    totals($queue, 0, 0, 0);
    check($raw->rawCommand('EXISTS', $legacy) === 0, 'legacy fixture cleanup');
    $raw->close();
    echo "AGGREGATE_PROFILE_OK: $profile\n";
} catch (Throwable $e) {
    $detail = $e instanceof LogicException
        && preg_match('/\A[a-zA-Z0-9 _-]{1,100}\z/', $e->getMessage())
        ? $e->getMessage() : get_class($e);
    $reason = str_contains(strtoupper($e->getMessage()), 'NOPERM')
        ? 'ACL_DENIAL' : 'CHECK_OR_RUNTIME_ERROR';
    fwrite(STDERR, "AGGREGATE_TEST_FAILED: $profile $stage $reason $detail\n");
    exit(1);
}
