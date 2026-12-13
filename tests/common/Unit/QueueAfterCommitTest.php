<?php

use Illuminate\Container\Container;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Queue\Connectors\RedisConnector;
use Illuminate\Queue\LuaScripts;
use Illuminate\Queue\RedisQueue;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Redis\RedisManager;

it('enables after-commit dispatch for Redis without changing the other queue drivers', function () {
    $config = require dirname(__DIR__, 3).'/config/queue.php';

    expect($config['connections']['redis']['after_commit'])->toBeTrue()
        ->and($config['connections']['redis']['block_for'])->toBeNull()
        ->and($config['connections']['database']['after_commit'])->toBeFalse()
        ->and($config['connections']['beanstalkd']['after_commit'])->toBeFalse()
        ->and($config['connections']['sqs']['after_commit'])->toBeFalse();
});

it('dispatches Redis jobs only after a successful transaction or without a transaction', function (string $scenario) {
    $previous = Container::getInstance();

    try {
        $container = new Container;
        Container::setInstance($container);
        $transactions = new DatabaseTransactionsManager;
        $container->instance('db.transactions', $transactions);
        $config = require dirname(__DIR__, 3).'/config/queue.php';
        $settings = array_replace($config['connections']['redis'], [
            'connection' => 'default',
            'queue' => 'fixture',
        ]);
        $pushes = 0;
        $connection = $this->createMock(PhpRedisConnection::class);
        $connection->method('isCluster')->willReturn(false);
        $connection->expects($scenario === 'rollback' ? $this->never() : $this->once())
            ->method('eval')->willReturnCallback(function ($script, $numberOfKeys, ...$arguments) use (&$pushes) {
                expect($script)->toBe(LuaScripts::push())
                    ->and($numberOfKeys)->toBe(2)
                    ->and($arguments[0])->toBe('queues:fixture')
                    ->and($arguments[1])->toBe('queues:fixture:notify');
                $payload = json_decode($arguments[2], true, 512, JSON_THROW_ON_ERROR);
                expect($payload['job'])->toBe('FixtureJob@handle');
                $pushes++;

                return 1;
            });
        $redis = $this->createMock(RedisManager::class);
        $redis->expects($scenario === 'rollback' ? $this->never() : $this->atLeastOnce())
            ->method('connection')->with('default')->willReturn($connection);
        $queue = (new RedisConnector($redis))->connect($settings);
        expect($queue)->toBeInstanceOf(RedisQueue::class);
        $queue->setContainer($container);
        $queue->setConnectionName('redis');

        if ($scenario !== 'no transaction') {
            $transactions->begin('pgsql', 1);
        }
        if ($scenario === 'nested commit') {
            $transactions->begin('pgsql', 2);
        }

        // Exercise the framework's real push path, with only Redis I/O mocked.
        $queue->push('FixtureJob@handle', ['fixture' => true]);

        if ($scenario === 'no transaction') {
            expect($pushes)->toBe(1);
        } else {
            expect($pushes)->toBe(0);

            if ($scenario === 'rollback') {
                $transactions->rollback('pgsql', 0);
                expect($pushes)->toBe(0);
            } else {
                if ($scenario === 'nested commit') {
                    $transactions->commit('pgsql', 2, 1);
                    expect($pushes)->toBe(0);
                }
                $transactions->commit('pgsql', 1, 0);
                expect($pushes)->toBe(1);
            }
        }
    } finally {
        Container::setInstance($previous);
    }
})->with(['commit', 'rollback', 'nested commit', 'no transaction']);
