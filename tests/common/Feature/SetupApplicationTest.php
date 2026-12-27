<?php

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('initializes a missing application key once and runs the default migrations without a site profile', function () {
    $directory = sys_get_temp_dir().'/heji-setup-'.bin2hex(random_bytes(12));
    File::ensureDirectoryExists($directory);
    $environmentPath = $this->app->environmentPath();
    $this->app->useEnvironmentPath($directory);
    $file = $this->app->environmentFilePath();
    File::put($file, "APP_KEY=\n");
    config(['app.key' => '']);

    Artisan::registerCommand(new ClosureCommand('migrate {--force}', function (): int {
        expect($this->option('force'))->toBeTrue();
        $this->line('Default migration invoked.');

        return self::SUCCESS;
    }));

    try {
        $this->artisan('heji:setup')->expectsOutput('Default migration invoked.')->assertSuccessful();
        $key = config('app.key');
        expect($key)->toStartWith('base64:')->and(File::get($file))->toBe("APP_KEY={$key}\n");

        $this->artisan('heji:setup')->expectsOutput('Default migration invoked.')->assertSuccessful();
        expect(config('app.key'))->toBe($key)->and(File::get($file))->toBe("APP_KEY={$key}\n");
    } finally {
        $this->app->useEnvironmentPath($environmentPath);
        File::deleteDirectory($directory);
    }
});

it('stops setup when the application key could not be initialized', function () {
    config(['app.key' => '']);
    Artisan::registerCommand(new ClosureCommand('key:generate', fn (): int => 0));
    Artisan::registerCommand(new ClosureCommand('migrate {--force}', function (): int {
        throw new LogicException('Migrations must not run when the key is missing.');
    }));

    $this->artisan('heji:setup')
        ->expectsOutput('The application key could not be initialized.')
        ->assertFailed();
});

it('uses the configured PostgreSQL administrator and suppresses prompting when a deployment secret is supplied', function () {
    config(['heji.profile' => 'recipe.dev']);
    Artisan::registerCommand(new ClosureCommand('heji:database:deploy {--administrator=postgres}', function (): int {
        expect($this->option('administrator'))->toBe('test_db_admin')
            ->and($this->input->isInteractive())->toBeFalse();
        $this->line('Site database deployment invoked.');

        return self::SUCCESS;
    }));

    $previousRole = getenv('HEJI_DATABASE_DEPLOY_ADMINISTRATOR', true);
    $previousSecret = getenv('HEJI_DATABASE_DEPLOY_PASSWORD', true);
    putenv('HEJI_DATABASE_DEPLOY_ADMINISTRATOR=test_db_admin');
    putenv('HEJI_DATABASE_DEPLOY_PASSWORD=test-deployment-secret');

    try {
        $this->artisan('heji:setup')->expectsOutput('Site database deployment invoked.')->assertSuccessful();
    } finally {
        putenv($previousRole === false
            ? 'HEJI_DATABASE_DEPLOY_ADMINISTRATOR'
            : 'HEJI_DATABASE_DEPLOY_ADMINISTRATOR='.$previousRole);
        putenv($previousSecret === false
            ? 'HEJI_DATABASE_DEPLOY_PASSWORD'
            : 'HEJI_DATABASE_DEPLOY_PASSWORD='.$previousSecret);
    }
});
