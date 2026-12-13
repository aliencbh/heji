<?php

use App\common\Cache\SiteRedisStore;
use App\common\Providers\SiteCacheProtectionServiceProvider;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Cache\Console\ClearCommand;
use Illuminate\Cache\RedisStore;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\ProviderRepository;
use Illuminate\Redis\RedisManager;
use Symfony\Component\Console\Tester\CommandTester;

it('registers cache flush protection in the common providers', function () {
    expect(require dirname(__DIR__, 3).'/bootstrap/common/providers.php')
        ->toContain(SiteCacheProtectionServiceProvider::class);
});

it('refuses database-wide flushes without opening a Redis connection', function () {
    $redis = $this->createMock(RedisManager::class);
    $redis->expects($this->never())->method('connection');
    $store = new SiteRedisStore($redis, 'cache:', 'cache', false);

    expect($store->flush())->toBeFalse()
        ->and($store->flushLocks())->toBeFalse();
});

it('keeps normal cache and session configuration while protecting selected site stores', function (?string $profile) {
    $previous = Application::getInstance();
    $property = new ReflectionProperty(ClearCommand::class, 'prohibitedFromRunning');
    $wasProhibited = $property->getValue();

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository([
            'heji' => ['profile' => $profile],
            'cache' => [
                'default' => 'redis', 'prefix' => 'cache:', 'serializable_classes' => false,
                'stores' => [
                    'redis' => ['driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'cache'],
                    'redis_session' => ['driver' => 'redis', 'connection' => 'default', 'lock_connection' => 'default', 'prefix' => 'session:'],
                ],
            ],
        ]));
        $redis = $this->createMock(RedisManager::class);
        $redis->expects($this->never())->method('connection');
        $app->instance('redis', $redis);
        $manager = new CacheManager($app);
        $app->instance('cache', $manager);
        (new SiteCacheProtectionServiceProvider($app))->register();

        $ordinary = $manager->store('redis');
        $session = $manager->store('redis_session');
        $ondemand = $manager->build(['driver' => 'redis', 'connection' => 'cache']);
        $expected = $profile === null ? RedisStore::class : SiteRedisStore::class;

        expect(get_class($ordinary->getStore()))->toBe($expected)
            ->and(get_class($session->getStore()))->toBe($expected)
            ->and(get_class($ondemand->getStore()))->toBe($expected)
            ->and($ordinary->getStore()->getPrefix())->toBe('cache:')
            ->and($session->getStore()->getPrefix())->toBe('session:')
            ->and($ordinary->getStore()->hasSeparateLockStore())->toBeFalse()
            ->and($session->getStore()->hasSeparateLockStore())->toBeFalse()
            ->and($property->getValue())->toBe($profile !== null);

        if ($profile !== null) {
            expect($ordinary->flush())->toBeFalse()
                ->and($ordinary->clear())->toBeFalse()
                ->and($ordinary->flushLocks())->toBeFalse()
                ->and($session->flush())->toBeFalse()
                ->and($session->flushLocks())->toBeFalse()
                ->and($ondemand->flush())->toBeFalse();
        }
    } finally {
        ClearCommand::prohibit($wasProhibited);
        Application::setInstance($previous);
    }
})->with([
    'shop' => ['shop'],
    'shop.dev' => ['shop.dev'],
    'stock' => ['stock'],
    'stock.dev' => ['stock.dev'],
    'recipe' => ['recipe'],
    'recipe.dev' => ['recipe.dev'],
    'native environment' => [null],
]);

it('rejects cache clear command variants before touching the store or filesystem', function (array $input) {
    $previous = Application::getInstance();
    $property = new ReflectionProperty(ClearCommand::class, 'prohibitedFromRunning');
    $wasProhibited = $property->getValue();

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('env', 'testing');
        $app->instance('config', new Repository(['heji' => ['profile' => 'shop']]));
        $manager = $this->createMock(CacheManager::class);
        $manager->expects($this->once())->method('extend')->willReturnSelf();
        $manager->expects($this->never())->method('store');
        $app->instance('cache', $manager);
        $files = $this->createMock(Filesystem::class);
        $files->expects($this->never())->method('exists');
        $files->expects($this->never())->method('delete');
        (new SiteCacheProtectionServiceProvider($app))->register();

        $command = new ClearCommand($manager, $files);
        $command->setLaravel($app);
        $tester = new CommandTester($command);

        expect($tester->execute($input, ['interactive' => false]))->toBe(1);
    } finally {
        ClearCommand::prohibit($wasProhibited);
        Application::setInstance($previous);
    }
})->with([
    'default' => [[]],
    'explicit redis' => [['store' => 'redis']],
    'session store' => [['store' => 'redis_session']],
    'locks' => [['--locks' => true]],
    'session locks' => [['store' => 'redis_session', '--locks' => true]],
    'tags' => [['--tags' => 'products']],
]);

it('registers protection before Laravel loads its deferred cache provider', function () {
    $previous = Application::getInstance();
    $property = new ReflectionProperty(ClearCommand::class, 'prohibitedFromRunning');
    $wasProhibited = $property->getValue();
    $files = new Filesystem;
    $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'heji-cache-provider-'.bin2hex(random_bytes(12));
    $files->ensureDirectoryExists($directory);

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository([
            'heji' => ['profile' => 'shop'],
            'cache' => [
                'default' => 'redis', 'prefix' => 'cache:', 'serializable_classes' => false,
                'stores' => [
                    'redis' => ['driver' => 'redis', 'connection' => 'cache', 'lock_connection' => 'cache'],
                    'redis_session' => ['driver' => 'redis', 'connection' => 'default', 'lock_connection' => 'default', 'prefix' => 'session:'],
                ],
            ],
        ]));
        $redis = $this->createMock(RedisManager::class);
        $redis->expects($this->never())->method('connection');
        $app->instance('redis', $redis);

        expect($app->bound('cache'))->toBeFalse();

        // Exercise the actual framework order: eager register, then deferred map.
        (new ProviderRepository($app, $files, $directory.'/services.php'))->load([
            CacheServiceProvider::class,
            SiteCacheProtectionServiceProvider::class,
        ]);

        expect($app->resolved('cache'))->toBeFalse()
            ->and($app->isDeferredService('cache'))->toBeTrue()
            ->and($property->getValue())->toBeTrue();

        $manager = $app->make(CacheManager::class);
        $ordinary = $manager->store('redis');
        $session = $manager->store('redis_session');

        expect($manager)->toBe($app->make('cache'))
            ->and($ordinary->getStore())->toBeInstanceOf(SiteRedisStore::class)
            ->and($session->getStore())->toBeInstanceOf(SiteRedisStore::class)
            ->and($ordinary->getStore()->getPrefix())->toBe('cache:')
            ->and($session->getStore()->getPrefix())->toBe('session:')
            ->and($ordinary->flush())->toBeFalse()
            ->and($session->flush())->toBeFalse()
            ->and($ordinary->flushLocks())->toBeFalse()
            ->and($session->flushLocks())->toBeFalse();
    } finally {
        ClearCommand::prohibit($wasProhibited);
        Application::setInstance($previous);
        $files->deleteDirectory($directory);
    }
});
