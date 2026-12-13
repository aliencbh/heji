<?php

use App\common\Providers\ModuleServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Migrations\MigrationRepositoryInterface;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;

it('registers only the selected module migration paths before or after migrator resolution', function (?string $profile, array $modules, bool $resolvedFirst) {
    $previous = Application::getInstance();
    $files = new Filesystem;
    $directory = sys_get_temp_dir().'/heji-module-migrations-'.bin2hex(random_bytes(16));

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->useDatabasePath($directory);
        $app->instance('config', new Repository(['heji' => ['profile' => $profile]]));

        // Use real migration discovery, without running migrations or opening SQL.
        $repository = $this->createMock(MigrationRepositoryInterface::class);
        $resolver = $this->createMock(ConnectionResolverInterface::class);
        $resolver->expects($this->never())->method('connection');
        $app->singleton('migrator', fn () => new Migrator($repository, $resolver, $files));

        $fixtures = ['migrations' => 'base', 'common/migrations' => 'common', 'shop/migrations' => 'shop', 'stock/migrations' => 'stock', 'recipe/migrations' => 'recipe'];
        foreach ($fixtures as $path => $name) {
            $files->ensureDirectoryExists($app->databasePath($path));
            $files->put($app->databasePath($path.'/2026_01_01_000000_create_'.$name.'_fixture.php'), '<?php');
        }

        if ($resolvedFirst) {
            expect($app->make('migrator')->paths())->toBe([]);
        }

        (new ModuleServiceProvider($app))->boot();
        $migrator = $app->make('migrator');
        $expectedPaths = array_map(fn (string $module) => $app->databasePath($module.'/migrations'), $modules);
        expect($migrator->paths())->toBe($expectedPaths);

        $expectedNames = array_map(fn (string $name) => '2026_01_01_000000_create_'.$name.'_fixture', ['base', ...$modules]);
        sort($expectedNames);
        expect(array_keys($migrator->getMigrationFiles([$app->databasePath('migrations'), ...$migrator->paths()])))->toBe($expectedNames);
    } finally {
        $files->deleteDirectory($directory);
        Application::setInstance($previous);
    }
})->with([
    'shop' => ['shop', ['common', 'shop']],
    'shop.dev' => ['shop.dev', ['common', 'shop']],
    'stock' => ['stock', ['common', 'stock']],
    'stock.dev' => ['stock.dev', ['common', 'stock']],
    'recipe' => ['recipe', ['common', 'recipe']],
    'recipe.dev' => ['recipe.dev', ['common', 'recipe']],
    'native environment' => [null, ['common', 'shop', 'stock', 'recipe']],
])->with(['unresolved migrator' => [false], 'resolved migrator' => [true]]);

it('rejects an invalid module profile rather than loading all migrations', function () {
    $previous = Application::getInstance();

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository(['heji' => ['profile' => '../shop']]));
        expect(fn () => (new ModuleServiceProvider($app))->boot())->toThrow(ValueError::class);
        expect($app->resolved('migrator'))->toBeFalse();
    } finally {
        Application::setInstance($previous);
    }
});
