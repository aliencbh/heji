<?php

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

// Run each real Laravel bootstrap in an isolated PHP process. No project dotenv
// files, project cache files or databases are changed by these tests.
function hejiProfileBootstrap(string|false $profile, array $files = [], array $overrides = [], array $arguments = []): Process
{
    $root = dirname(__DIR__, 3);
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'heji-profile-'.bin2hex(random_bytes(12));
    $filesystem = new Filesystem;
    $filesystem->ensureDirectoryExists($base.'/config');
    $filesystem->ensureDirectoryExists($base.'/bootstrap/cache');

    try {
        $filesystem->copy($root.'/config/heji.php', $base.'/config/heji.php');
        $filesystem->put($base.'/config/app.php', <<<'CONFIG'
<?php
return [
    'env' => env('APP_ENV', 'production'),
    'debug' => (bool) env('APP_DEBUG', false),
    'timezone' => 'UTC',
];
CONFIG);
        foreach ($files as $name => $contents) {
            $filesystem->put($base.'/'.$name, $contents);
        }

        $script = <<<'SCRIPT'
require $argv[1];
try {
    $app = new \App\common\Foundation\SiteApplication($argv[2]);
    $app->dontMergeFrameworkConfiguration();
    $app->bootstrapWith([
        \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables::class,
        \Illuminate\Foundation\Bootstrap\LoadConfiguration::class,
    ]);
    echo json_encode([
        'file' => $app->environmentFile(),
        'profile' => $app->siteProfile()?->value,
        'environment' => $app['config']->get('app.env'),
        'debug' => $app['config']->get('app.debug'),
        'cached' => $app->configurationIsCached(),
        'cache' => basename($app->getCachedConfigPath()),
        'routes' => basename($app->getCachedRoutesPath()),
        'events' => basename($app->getCachedEventsPath()),
        'services' => basename($app->getCachedServicesPath()),
        'packages' => basename($app->getCachedPackagesPath()),
    ], JSON_THROW_ON_ERROR);
} catch (\Throwable $e) {
    fwrite(STDERR, $e->getMessage());
    exit(1);
}
SCRIPT;
        $process = new Process(
            [PHP_BINARY, '-r', $script, '--', $root.'/vendor/autoload.php', $base, ...$arguments],
            $root,
            array_replace([
                'HEJI_SITE_PROFILE' => $profile,
                'APP_ENV' => false,
                'APP_DEBUG' => false,
                'APP_RUNNING_IN_CONSOLE' => false,
                'APP_CONFIG_CACHE' => false,
                'APP_ROUTES_CACHE' => false,
                'APP_EVENTS_CACHE' => false,
                'APP_SERVICES_CACHE' => false,
                'APP_PACKAGES_CACHE' => false,
            ], $overrides),
        );
        $process->run();

        return $process;
    } finally {
        $filesystem->deleteDirectory($base);
    }
}

it('bootstraps each site from exactly its selected dotenv file', function (string $profile, string $environment, bool $debug) {
    $process = hejiProfileBootstrap($profile, [
        '.env' => "APP_ENV=testing\nAPP_DEBUG=false\n",
        '.env.'.$profile => 'APP_ENV='.$environment."\nAPP_DEBUG=".($debug ? 'true' : 'false')."\n",
    ], ['APP_CONFIG_CACHE' => 'bootstrap/cache/unsafe.php']);

    expect($process->getExitCode())->toBe(0);
    $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

    expect($result)->toMatchArray([
        'file' => '.env.'.$profile,
        'profile' => $profile,
        'environment' => $environment,
        'debug' => $debug,
        'cached' => false,
        'cache' => $profile.'-config.php',
        'routes' => $profile.'-routes-v7.php',
        'events' => $profile.'-events.php',
        'services' => $profile.'-services.php',
        'packages' => $profile.'-packages.php',
    ]);
})->with([
    ['shop', 'production', false],
    ['shop.dev', 'local', true],
    ['stock', 'production', false],
    ['stock.dev', 'local', true],
    ['recipe', 'production', false],
    ['recipe.dev', 'local', true],
]);

it('preserves the native testing environment without a site selector', function () {
    $process = hejiProfileBootstrap(false, [
        '.env.testing' => "APP_ENV=testing\nAPP_DEBUG=true\n",
    ], ['APP_ENV' => 'testing', 'HTTP_HEJI_SITE_PROFILE' => 'shop']);

    expect($process->getExitCode())->toBe(0);
    expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toMatchArray([
        'file' => '.env.testing', 'profile' => null, 'environment' => 'testing', 'cache' => 'config.php',
    ]);
});

it('preserves the native default dotenv file', function () {
    $process = hejiProfileBootstrap(false, ['.env' => "APP_ENV=local\nAPP_DEBUG=true\n"]);

    expect($process->getExitCode())->toBe(0);
    expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toMatchArray([
        'file' => '.env', 'profile' => null, 'environment' => 'local',
    ]);
});

it('rejects unsafe bootstrap attempts before providers are loaded', function (string|false $profile, array $files, array $environment, array $arguments, string $error) {
    $process = hejiProfileBootstrap($profile, $files, $environment, $arguments);

    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain($error);
})->with([
    ['../shop', [], [], [], 'Invalid HEJI_SITE_PROFILE'],
    ['shop', ['.env' => "APP_ENV=production\n"], [], [], 'missing or unreadable'],
    ['shop', ['.env.shop' => "APP_ENV=production\nAPP_DEBUG=true\n"], [], [], 'configuration mismatch'],
    ['shop.dev', ['.env.shop.dev' => "APP_ENV=production\nAPP_DEBUG=false\n"], [], [], 'configuration mismatch'],
    ['shop', ['.env.shop' => "APP_ENV=production\n"], ['APP_ENV' => 'testing'], [], 'configuration mismatch'],
    ['shop', ['.env.shop' => "APP_ENV=production\n", '.env.shop.production' => "APP_ENV=production\n"], ['APP_ENV' => 'production'], [], 'Unexpected site environment file'],
    ['shop', ['.env.shop' => "APP_ENV=production\n"], [], ['--env=testing'], 'without --env'],
    [false, ['.env.shop' => "APP_ENV=production\n"], [], ['--env=shop'], 'using HEJI_SITE_PROFILE'],
    [false, [], ['APP_ENV' => 'stock'], [], 'using HEJI_SITE_PROFILE'],
]);

it('accepts only a matching profile cache and ignores the default config cache', function () {
    $files = [
        '.env.shop' => "APP_ENV=production\nAPP_DEBUG=false\n",
        'bootstrap/cache/config.php' => '<?php throw new RuntimeException("Default cache must not be loaded");',
        'bootstrap/cache/shop-config.php' => '<?php return '.var_export([
            'app' => ['env' => 'production', 'debug' => false, 'timezone' => 'UTC'],
            'heji' => ['profile' => 'shop'],
        ], true).';',
    ];
    $process = hejiProfileBootstrap('shop', $files);

    expect($process->getExitCode())->toBe(0);
    expect(json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR))->toMatchArray([
        'file' => '.env.shop', 'profile' => 'shop', 'cached' => true,
    ]);

    $files['bootstrap/cache/shop-config.php'] = str_replace("'shop'", "'stock'", $files['bootstrap/cache/shop-config.php']);
    $process = hejiProfileBootstrap('shop', $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('configuration mismatch');

    $files['bootstrap/cache/config.php'] = $files['bootstrap/cache/shop-config.php'];
    $process = hejiProfileBootstrap(false, $files);
    expect($process->getExitCode())->not->toBe(0);
    expect($process->getErrorOutput())->toContain('cannot be used without a profile');
});
