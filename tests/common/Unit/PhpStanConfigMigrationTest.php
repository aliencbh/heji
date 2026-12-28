<?php

use App\common\Http\Controllers\DatabaseBackupController;
use Illuminate\Database\Connection;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Pulse\Recorders\Servers;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('preserves valid monitoring configuration and rejects non-string environment values', function () {
    $keys = ['APP_NAME', 'HORIZON_PREFIX', 'PULSE_SERVER_DIRECTORIES'];
    $originalEnv = $_ENV;
    $originalServer = $_SERVER;
    $originalProcess = [];
    foreach ($keys as $key) {
        $originalProcess[$key] = getenv($key);
    }

    $set = static function (string $key, ?string $value): void {
        if ($value === null) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);

            return;
        }

        $_ENV[$key] = $_SERVER[$key] = $value;
        putenv($key.'='.$value);
    };

    try {
        foreach ($keys as $key) {
            $set($key, null);
        }

        $horizon = require config_path('horizon.php');
        $pulse = require config_path('pulse.php');
        expect($horizon['prefix'])->toBe('laravel_horizon:')
            ->and($pulse['recorders'][Servers::class]['directories'])->toBe(['/']);

        $set('APP_NAME', 'Heji Shop');
        $set('PULSE_SERVER_DIRECTORIES', '/:/var/lib/postgresql');
        $horizon = require config_path('horizon.php');
        $pulse = require config_path('pulse.php');
        expect($horizon['prefix'])->toBe('heji_shop_horizon:')
            ->and($pulse['recorders'][Servers::class]['directories'])->toBe(['/', '/var/lib/postgresql']);

        $set('HORIZON_PREFIX', 'heji_shop_custom:');
        $horizon = require config_path('horizon.php');
        expect($horizon['prefix'])->toBe('heji_shop_custom:');

        foreach (['false', 'true', 'null'] as $invalid) {
            $set('APP_NAME', $invalid);
            expect(fn () => require config_path('horizon.php'))
                ->toThrow(InvalidArgumentException::class, 'APP_NAME must be a string.');

            $set('PULSE_SERVER_DIRECTORIES', $invalid);
            expect(fn () => require config_path('pulse.php'))
                ->toThrow(InvalidArgumentException::class, 'PULSE_SERVER_DIRECTORIES must be a string.');
        }
    } finally {
        $_ENV = $originalEnv;
        $_SERVER = $originalServer;
        foreach ($originalProcess as $key => $value) {
            putenv($value === false ? $key : $key.'='.$value);
        }
    }
});

it('rejects noncanonical backup dates before invoking the parser', function (string $value) {
    $controller = new DatabaseBackupController;
    $parse = new ReflectionMethod($controller, 'parseDate');

    expect(fn () => $parse->invoke($controller, $value, true))
        ->toThrow(ValidationException::class);
})->with([
    'embedded null' => ["2028-02-29\0"],
    'trailing newline' => ["2028-02-29\n"],
    'noncanonical month' => ['2028-2-29'],
]);

/**
 * Build real Laravel schema blueprints without allowing a PDO connection.
 * The migrations are exercised through mocked schema builders; no table
 * is created, altered or dropped in any database by these tests.
 */
function phpStanMigrationBlueprintConnection(): PostgresConnection
{
    $connection = new PostgresConnection(
        static fn () => throw new RuntimeException('Unexpected database access in migration unit test.'),
        'heji_testing',
        '',
        ['driver' => 'pgsql'],
    );
    $connection->getSchemaBuilder();

    return $connection;
}

it('retains activity log migration definitions and reverses all three migrations', function () {
    config([
        'activitylog.database_connection' => 'phpstan_activity_test',
        'activitylog.table_name' => 'phpstan_activity_log',
    ]);

    $connection = phpStanMigrationBlueprintConnection();
    $builder = Mockery::mock(Builder::class);
    $schemaConnection = Mockery::mock(Connection::class);
    $schemaConnection->shouldReceive('getSchemaBuilder')->andReturn($builder);
    DB::shouldReceive('connection')->with('phpstan_activity_test')->andReturn($schemaConnection);

    $created = null;
    $changes = [];
    $builder->shouldReceive('create')->once()
        ->with('phpstan_activity_log', Mockery::type(Closure::class))
        ->andReturnUsing(function (string $table, Closure $callback) use ($connection, &$created): void {
            $created = new Blueprint($connection, $table, $callback);
        });
    $builder->shouldReceive('table')->times(4)
        ->with('phpstan_activity_log', Mockery::type(Closure::class))
        ->andReturnUsing(function (string $table, Closure $callback) use ($connection, &$changes): void {
            $changes[] = new Blueprint($connection, $table, $callback);
        });
    $builder->shouldReceive('dropIfExists')->once()->with('phpstan_activity_log');

    require_once database_path('migrations/2026_12_28_175357_create_activity_log_table.php');
    require_once database_path('migrations/2026_12_28_175358_add_event_column_to_activity_log_table.php');
    require_once database_path('migrations/2026_12_28_175359_add_batch_uuid_column_to_activity_log_table.php');

    $migrations = [new CreateActivityLogTable, new AddEventColumnToActivityLogTable, new AddBatchUuidColumnToActivityLogTable];
    foreach ($migrations as $migration) {
        foreach (['up', 'down'] as $method) {
            expect((string) (new ReflectionMethod($migration, $method))->getReturnType())->toBe('void');
        }
        $migration->up();
    }
    foreach (array_reverse($migrations) as $migration) {
        $migration->down();
    }

    expect($created)->toBeInstanceOf(Blueprint::class)
        ->and(collect($created->getColumns())->pluck('name')->all())->toBe([
            'id', 'log_name', 'description', 'subject_type', 'subject_id',
            'causer_type', 'causer_id', 'properties', 'created_at', 'updated_at',
        ])
        ->and($changes)->toHaveCount(4);

    $event = $changes[0]->getColumns()[0];
    $batch = $changes[1]->getColumns()[0];
    expect($event->name)->toBe('event')
        ->and($event->type)->toBe('string')
        ->and($event->nullable)->toBeTrue()
        ->and($event->after)->toBe('subject_type')
        ->and($batch->name)->toBe('batch_uuid')
        ->and($batch->type)->toBe('uuid')
        ->and($batch->nullable)->toBeTrue()
        ->and($batch->after)->toBe('properties')
        ->and(collect($changes[2]->getCommands())->firstWhere('name', 'dropColumn')->columns)->toBe(['batch_uuid'])
        ->and(collect($changes[3]->getCommands())->firstWhere('name', 'dropColumn')->columns)->toBe(['event']);
});

it('preserves Pulse key hashes and rollback operations for each supported database driver', function (string $driver, string $type) {
    config(['pulse.storage.database.connection' => 'phpstan_pulse_test']);
    $connection = phpStanMigrationBlueprintConnection();
    $driverConnection = Mockery::mock(Connection::class);
    $driverConnection->shouldReceive('getDriverName')->andReturn($driver);
    DB::shouldReceive('connection')->with('phpstan_pulse_test')->andReturn($driverConnection);

    $builder = Mockery::mock(Builder::class);
    Schema::swap($builder);
    $blueprints = [];
    $builder->shouldReceive('create')->times(3)
        ->andReturnUsing(function (string $table, Closure $callback) use ($connection, &$blueprints): void {
            $blueprints[$table] = new Blueprint($connection, $table, $callback);
        });

    $tables = ['pulse_values', 'pulse_entries', 'pulse_aggregates'];
    foreach ($tables as $table) {
        $builder->shouldReceive('dropIfExists')->once()->with($table);
    }

    $migration = require database_path('migrations/2026_12_28_175542_create_pulse_tables.php');
    $migration->up();
    expect(array_keys($blueprints))->toBe($tables);
    foreach ($blueprints as $blueprint) {
        $hash = collect($blueprint->getColumns())->firstWhere('name', 'key_hash');
        expect($hash)->not->toBeNull()
            ->and($hash->type)->toBe($type);

        if ($driver === 'pgsql') {
            expect($hash->storedAs)->toBe('md5("key")::uuid');
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            expect($hash->length)->toBe(16)
                ->and($hash->charset)->toBe('binary')
                ->and($hash->virtualAs)->toBe('unhex(md5(`key`))');
        }
    }
    $migration->down();
})->with([
    'postgresql' => ['pgsql', 'uuid'],
    'mysql' => ['mysql', 'char'],
    'mariadb' => ['mariadb', 'char'],
    'sqlite' => ['sqlite', 'string'],
]);

it('fails closed in each Pulse table definition if the driver is unsupported', function (int $tableIndex) {
    config(['pulse.storage.database.connection' => 'phpstan_pulse_test']);
    $connection = phpStanMigrationBlueprintConnection();
    $driverConnection = Mockery::mock(Connection::class);

    // The first driver lookup passes PulseMigration::shouldRun(). Inject
    // an unsupported driver during the selected table's definition.
    $drivers = [...array_fill(0, $tableIndex + 1, 'pgsql'), 'sqlsrv'];
    $driverConnection->shouldReceive('getDriverName')->andReturn(...$drivers);
    DB::shouldReceive('connection')->with('phpstan_pulse_test')->andReturn($driverConnection);

    $builder = Mockery::mock(Builder::class);
    Schema::swap($builder);
    $attempted = [];
    $builder->shouldReceive('create')->times($tableIndex + 1)
        ->andReturnUsing(function (string $table, Closure $callback) use ($connection, &$attempted): void {
            $attempted[] = $table;
            new Blueprint($connection, $table, $callback);
        });

    $migration = require database_path('migrations/2026_12_28_175542_create_pulse_tables.php');
    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Unsupported Pulse database driver.');
    expect($attempted)->toBe(array_slice(['pulse_values', 'pulse_entries', 'pulse_aggregates'], 0, $tableIndex + 1));
})->with([
    'values' => [0],
    'entries' => [1],
    'aggregates' => [2],
]);

it('retains the Pulse migration skip behavior for unsupported drivers when disabled in tests', function () {
    config([
        'pulse.enabled' => false,
        'pulse.storage.database.connection' => 'phpstan_pulse_test',
    ]);
    $driverConnection = Mockery::mock(Connection::class);
    $driverConnection->shouldReceive('getDriverName')->andReturn('sqlsrv');
    DB::shouldReceive('connection')->with('phpstan_pulse_test')->andReturn($driverConnection);

    $builder = Mockery::mock(Builder::class);
    $builder->shouldNotReceive('create');
    Schema::swap($builder);

    $migration = require database_path('migrations/2026_12_28_175542_create_pulse_tables.php');
    $migration->up();
    expect($migration->shouldRun())->toBeFalse();

    config(['pulse.enabled' => true]);
    expect(fn () => $migration->up())->toThrow(RuntimeException::class);
});
