<?php

namespace App\common\Foundation;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Env;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;

final class SiteApplication extends Application
{
    private readonly ?SiteProfile $profile;

    public function __construct($basePath = null)
    {
        // Only the server/CLI process environment may select a profile.
        // Do not use HTTP headers, request parameters, or a dotenv value.
        $this->profile = SiteProfile::resolve(getenv('HEJI_SITE_PROFILE', true));

        parent::__construct($basePath);

        $input = $this->runningInConsole() ? new ArgvInput : null;
        $option = $input?->hasParameterOption('--env', true)
            ? $input->getParameterOption('--env', null, true)
            : null;
        $externalEnvironment = Env::get('APP_ENV');

        if ($this->profile !== null) {
            if ($input?->hasParameterOption('--env', true)) {
                throw new RuntimeException('Use HEJI_SITE_PROFILE without --env for a site profile.');
            }

            $this->loadEnvironmentFrom($this->profile->environmentFile());

            if (! is_file($this->environmentFilePath()) || ! is_readable($this->environmentFilePath())) {
                throw new RuntimeException('Selected site environment file is missing or unreadable.');
            }
        } elseif ((is_string($option) && SiteProfile::tryFrom($option) !== null)
            || (is_string($externalEnvironment) && SiteProfile::tryFrom($externalEnvironment) !== null)) {
            throw new RuntimeException('Select site environment files using HEJI_SITE_PROFILE.');
        }

        $this->afterBootstrapping(LoadEnvironmentVariables::class, function (): void {
            $file = $this->environmentFile();

            if ($this->profile !== null && $file !== $this->profile->environmentFile()) {
                throw new RuntimeException('Unexpected site environment file. Bootstrap stopped.');
            }

            if ($this->profile === null && str_starts_with($file, '.env.')
                && SiteProfile::tryFrom(substr($file, 5)) !== null) {
                throw new RuntimeException('Site environment requires HEJI_SITE_PROFILE.');
            }
        });

        $this->afterBootstrapping(LoadConfiguration::class, function (): void {
            $config = $this['config'];

            if ($this->profile !== null) {
                $this->profile->assertConfiguration(
                    $this->environmentFile(),
                    $config->get('heji.profile'),
                    $config->get('app.env'),
                    $config->get('app.debug'),
                );

                $connection = $config->get('database.connections.pgsql');

                SiteDatabaseGuard::assertSafe(
                    $this->profile,
                    $config->get('database.default'),
                    $connection,
                );

                SiteRedisGuard::assertSafe(
                    $this->profile,
                    $config->get('database.redis'),
                    $connection['password'],
                );

                SiteSessionGuard::assertSafe(
                    $config->get('session'),
                    $config->get('cache'),
                );

                SiteCookieGuard::assertSafe(
                    $this->profile,
                    $config->get('session'),
                    $config->get('app'),
                );

                SiteCacheGuard::assertSafe($config->get('cache'));

                SiteQueueGuard::assertSafe($this->profile, $config->get('queue'));

                // Selected sites expose only their validated named SQL connection.
                $config->set('database.connections', ['pgsql' => $connection]);
            } elseif ($config->get('heji.profile') !== null) {
                throw new RuntimeException('Site configuration cannot be used without a profile.');
            }
        });
    }

    public function siteProfile(): ?SiteProfile
    {
        return $this->profile;
    }

    protected function normalizeCachePath($key, $default)
    {
        if ($this->profile === null) {
            return parent::normalizeCachePath($key, $default);
        }

        // Fixed, profile-specific paths also ignore external cache-path overrides.
        return $this->bootstrapPath($this->profile->cacheFile($default));
    }
}
