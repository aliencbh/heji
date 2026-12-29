<?php

use App\common\Foundation\SiteProfile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('requires an explicitly selected site database deployment', function () {
    $this->artisan('heji:database:deploy')
        ->expectsOutput('Select a site with HEJI_SITE_PROFILE.')
        ->assertFailed();
});

it('refuses deployment when the connection targets a different site', function () {
    config(['heji.profile' => SiteProfile::StockDev->value]);

    $this->artisan('heji:database:deploy')
        ->expectsOutput('The PostgreSQL connection does not match the selected site.')
        ->assertFailed();
});

it('requires an administrator distinct from the site role', function () {
    config([
        'heji.profile' => SiteProfile::StockDev->value,
        'database.connections.pgsql.database' => 'heji_stock_dev',
        'database.connections.pgsql.username' => 'heji_stock_dev',
    ]);

    $this->artisan('heji:database:deploy', ['--administrator' => 'heji_stock_dev'])
        ->expectsOutput('Use a separate PostgreSQL administrator role.')
        ->assertFailed();
});

it('deploys fresh migrations and repairs runtime access on a subsequent deployment', function () {
    $adminPassword = getenv('HEJI_AUDIT_TEST_ADMIN_PASSWORD');
    if ($adminPassword === false || $adminPassword === '') {
        $this->markTestSkipped('Requires the disposable PostgreSQL deployment fixture provisioned by CI.');
    }

    $configuration = config('database.connections.pgsql');
    $fixtureConfiguration = array_replace($configuration, [
        'database' => 'heji_stock_dev',
        'username' => 'postgres',
        'password' => $adminPassword,
    ]);
    config(['database.connections.site_deployment_fixture' => $fixtureConfiguration]);
    $fixture = DB::connection('site_deployment_fixture');
    expect($fixture->scalar(<<<'SQL'
        SELECT shobj_description(oid, 'pg_database')
        FROM pg_database WHERE datname = current_database()
        SQL))->toBe('Disposable Heji site deployment test database');

    config([
        'heji.profile' => SiteProfile::StockDev->value,
        'database.connections.pgsql.database' => 'heji_stock_dev',
        'database.connections.pgsql.username' => 'heji_stock_dev',
    ]);

    $previousSecret = getenv('HEJI_DATABASE_DEPLOY_PASSWORD', true);
    $previousAdministrator = getenv('HEJI_DATABASE_DEPLOY_ADMINISTRATOR', true);
    putenv('HEJI_DATABASE_DEPLOY_PASSWORD='.$adminPassword);
    putenv('HEJI_DATABASE_DEPLOY_ADMINISTRATOR=postgres');
    try {
        // An unrelated role with the expected writer name must roll back the fresh migrations too.
        $fixture->statement('CREATE ROLE heji_stock_dev_audit_writer NOLOGIN NOINHERIT');
        try {
            $this->artisan('heji:setup', ['--no-interaction' => true])
                ->expectsOutput('The audit writer role is already in use or has unsafe privileges.')
                ->assertFailed();
            expect($fixture->getSchemaBuilder()->hasTable('backend_categories'))->toBeFalse()
                ->and($fixture->getSchemaBuilder()->hasTable('migrations'))->toBeFalse();
        } finally {
            $fixture->statement('DROP ROLE heji_stock_dev_audit_writer');
        }

        $this->artisan('heji:setup', ['--no-interaction' => true])
            ->expectsOutput('Database migrations and permissions applied for heji_stock_dev.')
            ->assertSuccessful();
    } finally {
        putenv($previousSecret === false
            ? 'HEJI_DATABASE_DEPLOY_PASSWORD'
            : 'HEJI_DATABASE_DEPLOY_PASSWORD='.$previousSecret);
        putenv($previousAdministrator === false
            ? 'HEJI_DATABASE_DEPLOY_ADMINISTRATOR'
            : 'HEJI_DATABASE_DEPLOY_ADMINISTRATOR='.$previousAdministrator);
    }

    // Simulate an existing installation whose application owns a table and lacks a role grant.
    $fixture->statement('GRANT CREATE ON SCHEMA public TO heji_stock_dev');
    $fixture->statement('ALTER TABLE public.backend_categories OWNER TO heji_stock_dev');
    $fixture->statement('REVOKE SELECT ON public.backend_roles FROM heji_stock_dev');
    $categoryId = $fixture->table('backend_categories')->insertGetId(['name' => 'Existing category']);

    $this->artisan('heji:database:deploy')
        ->expectsQuestion('PostgreSQL administrator password', $adminPassword)
        ->assertSuccessful();

    expect($fixture->table('backend_categories')->where('id', $categoryId)->value('name'))->toBe('Existing category');
    $fixture->beginTransaction();
    try {
        $fixture->statement('SET LOCAL ROLE heji_stock_dev');
        expect($fixture->table('backend_roles')->orderBy('id')->first())->not->toBeNull();
        expect($fixture->table('backend_categories')->count())->toBe(1);

        $roleId = '01ka0000000000000000000001';
        $fixture->table('backend_roles')->insert(['id' => $roleId, 'name' => 'Deployment probe', 'pages' => '[]']);
        expect($fixture->table('backend_roles')->where('id', $roleId)->update(['pages' => '["home"]']))->toBe(1);
        $userId = $fixture->table('users')->insertGetId([
            'username' => 'deployment_probe',
            'email' => 'deployment-probe@example.test',
            'password' => 'test-sentinel',
            'backend_role_id' => $roleId,
        ]);
        $newCategoryId = $fixture->table('backend_categories')->insertGetId(['name' => 'Deployment probe']);
        expect($fixture->table('backend_categories')->where('id', $newCategoryId)->update(['name' => 'Updated probe']))->toBe(1);
        expect($fixture->table('backend_categories')->where('id', $newCategoryId)->delete())->toBe(1);

        $auditRow = $fixture->table('heji_database_audit')->where('source_table', 'users')
            ->where('record_key', (string) $userId)->where('operation', 'INSERT')->first();
        expect($auditRow)->not->toBeNull()
            ->and($fixture->table('heji_audit.users')->where('id', $auditRow->id)->exists())->toBeTrue();

        $permissions = $fixture->selectOne(<<<'SQL'
            SELECT has_any_column_privilege('public.heji_database_audit', 'INSERT') AS direct_audit_insert,
                   has_any_column_privilege('heji_audit.users', 'INSERT') AS direct_partition_insert,
                   has_function_privilege('heji_audit.capture_row()'::regprocedure, 'EXECUTE') AS trigger_execute,
                   has_table_privilege('public.migrations', 'INSERT') AS migrate_as_runtime,
                   has_table_privilege('public.backend_categories', 'TRIGGER') AS category_trigger,
                   has_schema_privilege('public', 'CREATE') AS schema_create
            SQL);
        expect((array) $permissions)->each->toBeFalse();
    } finally {
        $fixture->rollBack();
    }
});
