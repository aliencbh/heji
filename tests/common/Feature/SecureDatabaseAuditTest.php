<?php

use App\common\Foundation\SiteProfile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('requires an explicitly selected site', function () {
    $this->artisan('heji:audit:secure')
        ->expectsOutput('Select a site with HEJI_SITE_PROFILE.')
        ->assertFailed();
});

it('rejects a connection outside the selected site', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);

    $this->artisan('heji:audit:secure')
        ->expectsOutput('The PostgreSQL connection does not match the selected site.')
        ->assertFailed();
});

it('requires interactive input and a separate administrator', function (array $arguments) {
    config([
        'heji.profile' => SiteProfile::ShopDev->value,
        'database.connections.pgsql.database' => 'heji_shop_dev',
        'database.connections.pgsql.username' => 'heji_shop_dev',
    ]);

    $this->artisan('heji:audit:secure', $arguments)
        ->expectsOutput('Run interactively with a separate PostgreSQL administrator role.')
        ->assertFailed();
})->with([
    'non-interactive' => [['--no-interaction' => true]],
    'application role' => [['--administrator' => 'heji_shop_dev']],
]);

it('repairs the audit trigger for a restricted registration role and can be rerun', function () {
    $adminPassword = getenv('HEJI_AUDIT_TEST_ADMIN_PASSWORD');
    if ($adminPassword === false || $adminPassword === '') {
        $this->markTestSkipped('The disposable PostgreSQL audit permission fixture is only provisioned in CI.');
    }

    $fixtureConfiguration = array_replace(config('database.connections.pgsql'), [
        'database' => 'heji_shop_dev',
        'username' => 'postgres',
        'password' => $adminPassword,
    ]);
    config(['database.connections.audit_permission_fixture' => $fixtureConfiguration]);
    $fixture = DB::connection('audit_permission_fixture');
    expect($fixture->scalar(<<<'SQL'
        SELECT shobj_description(oid, 'pg_database')
        FROM pg_database WHERE datname = current_database()
        SQL))->toBe('Disposable Heji audit permission test database');

    $this->artisan('migrate', ['--database' => 'audit_permission_fixture', '--force' => true])->assertSuccessful();
    $fixture->statement('GRANT SELECT, INSERT, UPDATE, DELETE ON public.users TO heji_shop_dev');
    $fixture->statement('GRANT USAGE ON SEQUENCE public.users_id_seq TO heji_shop_dev');

    $user = ['username' => 'audit_probe', 'email' => 'audit_probe@example.test', 'password' => 'test-sentinel'];
    $fixture->statement('SET ROLE heji_shop_dev');
    try {
        expect(fn () => $fixture->table('users')->insert($user))->toThrow(QueryException::class, 'SQLSTATE[42501]');
    } finally {
        $fixture->statement('RESET ROLE');
    }

    config([
        'heji.profile' => SiteProfile::ShopDev->value,
        'database.connections.pgsql.database' => 'heji_shop_dev',
        'database.connections.pgsql.username' => 'heji_shop_dev',
    ]);

    $fixture->statement('CREATE ROLE heji_shop_dev_audit_writer NOLOGIN NOINHERIT');
    $this->artisan('heji:audit:secure')
        ->expectsQuestion('PostgreSQL administrator password', $adminPassword)
        ->expectsOutput('The audit writer role is already in use or has unsafe privileges.')
        ->assertFailed();
    $fixture->statement('DROP ROLE heji_shop_dev_audit_writer');

    $this->artisan('heji:audit:secure')
        ->expectsQuestion('PostgreSQL administrator password', $adminPassword)
        ->assertSuccessful();

    // Simulate the prior manual repair, which set the owner without adding the role comment.
    $fixture->statement('COMMENT ON ROLE heji_shop_dev_audit_writer IS NULL');
    $this->artisan('heji:audit:secure')
        ->expectsQuestion('PostgreSQL administrator password', $adminPassword)
        ->assertSuccessful();
    $this->artisan('heji:audit:secure')
        ->expectsQuestion('PostgreSQL administrator password', $adminPassword)
        ->assertSuccessful();

    $permissions = $fixture->selectOne(<<<'SQL'
        SELECT p.prosecdef, r.rolname, r.rolcanlogin,
            has_any_column_privilege('heji_shop_dev', 'public.heji_database_audit', 'INSERT') AS direct_insert,
            has_function_privilege('heji_shop_dev', p.oid, 'EXECUTE') AS direct_execute
        FROM pg_proc AS p JOIN pg_roles AS r ON r.oid = p.proowner
        WHERE p.oid = 'heji_audit.capture_row()'::regprocedure
        SQL);
    expect($permissions->prosecdef)->toBeTrue()
        ->and($permissions->rolname)->toBe('heji_shop_dev_audit_writer')
        ->and($permissions->rolcanlogin)->toBeFalse()
        ->and($permissions->direct_insert)->toBeFalse()
        ->and($permissions->direct_execute)->toBeFalse();

    $fixture->beginTransaction();
    try {
        $fixture->statement('SET LOCAL ROLE heji_shop_dev');
        $id = $fixture->table('users')->insertGetId($user);
        $fixture->table('users')->where('id', $id)->update(['username' => 'audit_probe_updated']);
        $fixture->table('users')->where('id', $id)->delete();
        $fixture->statement('RESET ROLE');

        $records = $fixture->table('heji_database_audit')->where('source_table', 'users')
            ->where('record_key', (string) $id)->orderBy('id')->get();
        expect($records->pluck('operation')->all())->toBe(['INSERT', 'UPDATE', 'DELETE'])
            ->and(json_decode($records[0]->after_data, true))->toHaveKey('username', 'audit_probe')->not->toHaveKey('password')
            ->and(json_decode($records[1]->after_data, true))->toHaveKey('username', 'audit_probe_updated')
            ->and(json_decode($records[2]->before_data, true))->toHaveKey('username', 'audit_probe_updated');
    } finally {
        $fixture->rollBack();
    }
});
