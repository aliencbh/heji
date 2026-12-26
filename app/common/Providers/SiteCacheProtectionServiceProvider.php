<?php

namespace App\common\Providers;

use App\common\Cache\SiteRedisStore;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\Console\ClearCommand;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class SiteCacheProtectionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // SiteApplication validates this configuration against the process profile
        // before providers are registered, including when config is cached.
        $selected = $this->app->make(ConfigRepository::class)->get('heji.profile') !== null;

        ClearCommand::prohibit($selected);

        if (! $selected) {
            return;
        }

        // CacheServiceProvider is deferred. Its services are added to the manifest
        // after eager providers register, so do not resolve the manager here.
        $this->callAfterResolving('cache', function (CacheManager $manager): void {
            // Preserve Laravel's Redis driver behavior except for database-wide flushes.
            // This also covers the dedicated redis_session store and on-demand Redis stores.
            $manager->extend('redis', function (Application $app, array $config) use ($manager): Repository {
                $connection = $config['connection'] ?? 'default';
                $store = new SiteRedisStore(
                    $app['redis'],
                    $config['prefix'] ?? $app['config']['cache.prefix'],
                    $connection,
                    $app['config']['cache.serializable_classes'] ?? null,
                );

                return $manager->repository(
                    $store->setLockConnection($config['lock_connection'] ?? $connection),
                    $config,
                );
            });
        });
    }
}
