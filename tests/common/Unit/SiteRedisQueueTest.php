<?php

use App\common\Foundation\SiteDatabaseGuard;
use App\common\Foundation\SiteProfile;
use App\common\Queue\SiteRedisConnector;
use App\common\Queue\SiteRedisQueue;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Redis\Connections\Connection;
use Laravel\Horizon\RedisQueue;

it('uses only the selected site queue without enumerating Redis keys', function (SiteProfile $profile): void {
    $identity = SiteDatabaseGuard::expectedIdentity($profile);
    $redis = Mockery::mock(Factory::class);
    $redis->shouldNotReceive('connection');
    $connector = new SiteRedisConnector($redis, $profile);
    $config = [
        'driver' => 'redis',
        'connection' => 'default',
        'queue' => $identity,
        'retry_after' => 90,
        'block_for' => null,
        'after_commit' => true,
    ];

    $queue = $connector->connect($config);

    expect($queue)->toBeInstanceOf(RedisQueue::class)
        ->and($queue->getQueue(null))->toBe('queues:'.$identity)
        ->and($queue->getQueue($identity))->toBe('queues:'.$identity)
        ->and((new ReflectionMethod($queue, 'allQueueNames'))->invoke($queue)->all())->toBe([$identity]);

    expect(fn () => (new ReflectionMethod($queue, 'scanQueueKeys'))->invoke($queue))
        ->toThrow(LogicException::class, 'Global queue enumeration prohibited');

    foreach (['default', 'other', $identity.':reserved', 'queues:'.$identity] as $name) {
        expect(fn () => $queue->getQueue($name))->toThrow(LogicException::class, 'Unapproved queue name');
        expect(fn () => $queue->size($name))->toThrow(LogicException::class, 'Unapproved queue name');
        expect(fn () => (new ReflectionMethod($queue, 'getQueueRedisKey'))->invoke($queue, $name))
            ->toThrow(LogicException::class, 'Unapproved queue name');
    }

    foreach ($config as $field => $value) {
        $invalid = $config;
        unset($invalid[$field]);
        expect(fn () => $connector->connect($invalid))->toThrow(LogicException::class);
        $invalid = $config;
        $invalid[$field] = 'invalid';
        expect(fn () => $connector->connect($invalid))->toThrow(LogicException::class);
    }

    expect(fn () => $connector->connect($config + ['unexpected' => true]))->toThrow(LogicException::class);

    $invalidQueue = new SiteRedisQueue($redis, 'default', 'default');
    expect(fn () => $invalidQueue->getQueue(null))->toThrow(LogicException::class, 'Invalid site queue identity');
    expect(fn () => (new ReflectionMethod($invalidQueue, 'getQueueRedisKey'))->invoke($invalidQueue))
        ->toThrow(LogicException::class, 'Invalid site queue identity');
})->with(SiteProfile::cases());

it('validates the final Redis key for the selected site', function (SiteProfile $profile): void {
    $identity = SiteDatabaseGuard::expectedIdentity($profile);

    foreach ([false, true] as $cluster) {
        $redis = Mockery::mock(Factory::class);
        $connection = Mockery::mock(Connection::class);
        $redis->shouldReceive('connection')->once()->with('default')->andReturn($connection);
        $connection->shouldReceive('isCluster')->once()->andReturn($cluster);

        $queue = new SiteRedisQueue($redis, $identity, 'default');
        $method = new ReflectionMethod($queue, 'getQueueRedisKey');

        if ($cluster) {
            // The current site ACL policy supports standalone Redis keys only.
            expect(fn () => $method->invoke($queue))->toThrow(LogicException::class, 'Unapproved queue name');
        } else {
            expect($method->invoke($queue))->toBe('queues:'.$identity)
                ->and($method->invoke($queue, $identity))->toBe('queues:'.$identity);
        }
    }
})->with(SiteProfile::cases());

it('rejects malformed default queue identities without opening Redis', function (): void {
    $redis = Mockery::mock(Factory::class);
    $redis->shouldNotReceive('connection');

    foreach ([null, false, true, 123, 1.5, [], new stdClass, '', 'default', 'heji_shop_dev_extra', "heji_shop\n"] as $identity) {
        $queue = new SiteRedisQueue($redis, $identity, 'default');

        expect(fn () => (new ReflectionMethod($queue, 'allQueueNames'))->invoke($queue))
            ->toThrow(LogicException::class, 'Invalid site queue identity');
    }
});
