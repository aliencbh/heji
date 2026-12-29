<?php

namespace App\common\Providers;

use App\common\Foundation\SiteDatabaseGuard;
use App\common\Foundation\SiteProfile;
use App\common\Foundation\SiteQueueGuard;
use App\common\Queue\SiteRedisConnector;
use App\common\Queue\SiteRedisQueue;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\ServiceProvider;
use LogicException;

final class SiteRedisQueueServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $config = $this->app->make(ConfigRepository::class);
        $profile = $config->get('heji.profile');

        if ($profile === null) {
            return;
        }

        if (! is_string($profile) || ($site = SiteProfile::tryFrom($profile)) === null) {
            throw new LogicException('Invalid site queue profile');
        }

        SiteQueueGuard::assertSafe($site, $config->get('queue'));
        $this->configureHorizon($config, SiteDatabaseGuard::expectedIdentity($site));

        // Horizon registers its Redis connector as a package provider before
        // application providers. Keep the same driver name and lifecycle events.
        $this->callAfterResolving(QueueManager::class, function (QueueManager $manager) use ($site): void {
            if ($manager->connected('redis')) {
                throw new LogicException('Site Redis queue resolved before protection');
            }

            $manager->addConnector('redis', fn (): SiteRedisConnector => new SiteRedisConnector(
                $this->app->make(Factory::class),
                $site,
            ));
        });
    }

    public function boot(): void
    {
        if ($this->app->make(ConfigRepository::class)->get('heji.profile') === null) {
            return;
        }

        // Resolving the queue object does not open a Redis connection.
        // Fail closed if package registration order changes.
        if (! ($this->app->make(QueueManager::class)->connection('redis') instanceof SiteRedisQueue)) {
            throw new LogicException('Site Redis queue connector not installed');
        }
    }

    private function configureHorizon(ConfigRepository $config, string $identity): void
    {
        $defaults = $config->get('horizon.defaults');
        $environments = $config->get('horizon.environments');
        $waits = $config->get('horizon.waits');
        $error = 'Unexpected site Horizon queue configuration';

        if (! is_array($defaults) || array_keys($defaults) !== ['supervisor-1']
            || ! is_array($supervisor = $defaults['supervisor-1'])
            || ($supervisor['connection'] ?? null) !== 'redis'
            || ! in_array($supervisor['queue'] ?? null, [['default'], [$identity]], true)
            || ! is_array($environments)
            || count($environments) !== 2
            || ! isset($environments['production'], $environments['local'])
            || ! is_array($waits) || count($waits) !== 1) {
            throw new LogicException($error);
        }

        $threshold = $waits['redis:'.$identity] ?? $waits['redis:default'] ?? null;

        if (! is_int($threshold) || $threshold < 1) {
            throw new LogicException($error);
        }

        foreach ($environments as $environment => $plan) {
            if (! is_array($plan) || array_keys($plan) !== ['supervisor-1']
                || ! is_array($options = $plan['supervisor-1'])
                || (array_key_exists('connection', $options) && $options['connection'] !== 'redis')
                || (array_key_exists('queue', $options)
                    && ! in_array($options['queue'], [['default'], [$identity]], true))) {
                throw new LogicException($error);
            }

            if (array_key_exists('queue', $options)) {
                $environments[$environment]['supervisor-1']['queue'] = [$identity];
            }
        }

        // Preserve all non-queue supervisor settings and the existing wait threshold.
        $defaults['supervisor-1']['queue'] = [$identity];
        $config->set('horizon.defaults', $defaults);
        $config->set('horizon.environments', $environments);
        $config->set('horizon.waits', ['redis:'.$identity => $threshold]);
    }
}
