<?php

use App\common\Foundation\SiteMigrationGuard;
use App\common\Providers\SiteMigrationProtectionServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;

it('registers the migration protection provider', function () {
    expect(require dirname(__DIR__, 3).'/bootstrap/common/providers.php')
        ->toContain(SiteMigrationProtectionServiceProvider::class);
});

it('rejects destructive maintenance and unapproved data or schema loading commands', function (string $command) {
    expect(fn () => SiteMigrationGuard::assertSafe($command, ['force' => true], sys_get_temp_dir()))
        ->toThrow(RuntimeException::class, 'database maintenance command is prohibited');
})->with(['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe', 'db:seed', 'schema:dump']);

it('rejects manual database or migration path overrides', function (string $command, array $options) {
    expect(fn () => SiteMigrationGuard::assertSafe($command, $options, sys_get_temp_dir()))
        ->toThrow(RuntimeException::class, 'migration scope override is prohibited');
})->with([
    'foreign module' => ['migrate', ['path' => ['database/stock/migrations']]],
    'own module override' => ['migrate', ['path' => ['database/shop/migrations']]],
    'traversal' => ['migrate', ['path' => ['../other']]],
    'absolute path' => ['migrate', ['realpath' => true]],
    'mixed paths' => ['migrate', ['path' => ['database/common/migrations', 'database/stock/migrations']]],
    'status path' => ['migrate:status', ['path' => ['database/recipe/migrations']]],
    'status realpath' => ['migrate:status', ['realpath' => true]],
    'alternate connection' => ['migrate', ['database' => 'sqlite']],
    'empty connection' => ['migrate', ['database' => '']],
    'status connection' => ['migrate:status', ['database' => 'mysql']],
    'install connection' => ['migrate:install', ['database' => 'mysql']],
]);

it('rejects unsafe migration options', function (array $options) {
    expect(fn () => SiteMigrationGuard::assertSafe('migrate', $options, sys_get_temp_dir()))
        ->toThrow(RuntimeException::class, 'migration options are prohibited');
})->with([
    'schema path' => [['schema-path' => 'foreign.sql']],
    'schema only' => [['schema-only' => true]],
    'seed' => [['seed' => true]],
    'seeder' => [['seeder' => 'ForeignSeeder']],
    'graceful' => [['graceful' => true]],
]);

it('allows normal migrations, status and installation and unrelated commands', function (string $command, array $options) {
    $directory = sys_get_temp_dir().'/heji-migration-guard-'.bin2hex(random_bytes(16));

    expect(fn () => SiteMigrationGuard::assertSafe($command, $options, $directory))
        ->not->toThrow(RuntimeException::class);
})->with([
    'default migration' => ['migrate', []],
    'explicit pgsql' => ['migrate', ['database' => 'pgsql', 'path' => [], 'force' => true]],
    'pretend' => ['migrate', ['pretend' => true]],
    'step' => ['migrate', ['step' => true]],
    'status' => ['migrate:status', ['database' => 'pgsql']],
    'install' => ['migrate:install', []],
    'list' => ['list', []],
    'non-migration options' => ['queue:failed', ['database' => 'other']],
]);

it('rejects automatic schema dump loading', function (string $filename) {
    $files = new Filesystem;
    $directory = sys_get_temp_dir().'/heji-migration-guard-'.bin2hex(random_bytes(16));

    try {
        $files->ensureDirectoryExists($directory.'/schema');
        $files->put($directory.'/schema/'.$filename, 'fixture');

        expect(fn () => SiteMigrationGuard::assertSafe('migrate', [], $directory))
            ->toThrow(RuntimeException::class, 'automatic schema loading is prohibited');
        expect(fn () => SiteMigrationGuard::assertSafe('migrate:status', [], $directory))
            ->not->toThrow(RuntimeException::class);
    } finally {
        $files->deleteDirectory($directory);
    }
})->with(['pgsql-schema.dump', 'pgsql-schema.sql']);

it('applies migration command protection only to selected sites', function (?string $profile) {
    $previous = Application::getInstance();
    $commands = [FreshCommand::class, RefreshCommand::class, ResetCommand::class, RollbackCommand::class, WipeCommand::class];
    $flags = [];
    foreach ($commands as $command) {
        $flags[$command] = (new ReflectionProperty($command, 'prohibitedFromRunning'))->getValue();
        $command::prohibit(false);
    }

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->useDatabasePath(sys_get_temp_dir().'/heji-migration-guard-'.bin2hex(random_bytes(16)));
        $app->instance('config', new Repository(['heji' => ['profile' => $profile]]));
        $events = new Dispatcher($app);
        (new SiteMigrationProtectionServiceProvider($app))->boot($events);

        expect($events->hasListeners(CommandStarting::class))->toBe($profile !== null);
        foreach ($commands as $command) {
            expect((new ReflectionProperty($command, 'prohibitedFromRunning'))->getValue())->toBe($profile !== null);
        }

        $definition = new InputDefinition([
            new InputOption('path', null, InputOption::VALUE_OPTIONAL | InputOption::VALUE_IS_ARRAY),
        ]);
        $output = new BufferedOutput;
        $bad = [
            new CommandStarting('migrate:fresh', new ArrayInput([]), $output),
            new CommandStarting('migrate', new ArrayInput(['--path' => ['database/foreign/migrations']], $definition), $output),
        ];
        foreach ($bad as $event) {
            if ($profile === null) {
                expect(fn () => $events->dispatch($event))->not->toThrow(RuntimeException::class);
            } else {
                expect(fn () => $events->dispatch($event))->toThrow(RuntimeException::class);
            }
        }
        foreach (['migrate', 'migrate:status', 'migrate:install', 'list'] as $command) {
            expect(fn () => $events->dispatch(new CommandStarting($command, new ArrayInput([]), $output)))
                ->not->toThrow(RuntimeException::class);
        }
    } finally {
        foreach ($flags as $command => $flag) {
            $command::prohibit($flag);
        }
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
