<?php

use Illuminate\Cache\CacheManager;
use Illuminate\Cache\RedisStore;
use Illuminate\Config\Repository;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Redis\RedisManager;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Session\EncryptedStore;
use Illuminate\Session\SessionManager;

it('defines a dedicated Redis session store with a fixed namespace', function () {
    $previous = Application::getInstance();

    try {
        new Application(dirname(__DIR__, 3));
        $cache = require dirname(__DIR__, 3).'/config/cache.php';

        expect($cache['stores']['redis_session'])->toBe([
            'driver' => 'redis',
            'connection' => 'default',
            'lock_connection' => 'default',
            'prefix' => 'session:',
        ])->and($cache['serializable_classes'])->toBeFalse();
    } finally {
        Application::setInstance($previous);
    }
});

it('resolves the encrypted session handler without changing the ordinary Redis cache store', function () {
    $previous = Application::getInstance();

    try {
        $app = new Application(dirname(__DIR__, 3));
        $cache = require dirname(__DIR__, 3).'/config/cache.php';
        $cache['default'] = 'array';
        $cache['prefix'] = 'ordinary-cache:';
        $cache['stores']['redis']['connection'] = 'cache';
        $cache['stores']['redis']['lock_connection'] = 'default';
        $app->instance('config', new Repository([
            'cache' => $cache,
            'session' => [
                'driver' => 'redis',
                'store' => 'redis_session',
                'connection' => 'default',
                'lifetime' => 120,
                'encrypt' => true,
                'cookie' => 'fixture-session',
                'serialization' => 'json',
            ],
        ]));
        $app->instance('encrypter', new Encrypter(random_bytes(32), 'AES-256-CBC'));

        $defaultConnection = $this->createMock(PhpRedisConnection::class);
        $cacheConnection = $this->createMock(PhpRedisConnection::class);
        $redis = $this->createMock(RedisManager::class);
        $redis->expects($this->exactly(4))->method('connection')->willReturnCallback(
            fn ($name) => match ($name) {
                'default' => $defaultConnection,
                'cache' => $cacheConnection,
            },
        );
        $app->instance('redis', $redis);
        $manager = new CacheManager($app);
        $app->instance('cache', $manager);

        $ordinary = $manager->store('redis')->getStore();
        $dedicated = $manager->store('redis_session')->getStore();
        $session = (new SessionManager($app))->driver();

        expect($session)->toBeInstanceOf(EncryptedStore::class);
        $handler = $session->getHandler();
        expect($handler)->toBeInstanceOf(CacheBasedSessionHandler::class);
        $store = $handler->getCache()->getStore();

        expect($store)->toBeInstanceOf(RedisStore::class)
            ->not->toBe($dedicated)
            ->and($store->getPrefix())->toBe('session:')
            ->and($store->connection())->toBe($defaultConnection)
            ->and($store->lockConnection())->toBe($defaultConnection)
            ->and($dedicated->getPrefix())->toBe('session:')
            ->and($dedicated->connection())->toBe($defaultConnection)
            ->and($ordinary->getPrefix())->toBe('ordinary-cache:')
            ->and($ordinary->connection())->toBe($cacheConnection)
            ->and($manager->getDefaultDriver())->toBe('array');
    } finally {
        Application::setInstance($previous);
    }
});
