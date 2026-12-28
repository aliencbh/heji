<?php

use App\Actions\Fortify\CreateNewUser;
use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendAccess;
use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['heji.profile' => null]);
    $this->withoutVite();
    $verifier = Mockery::mock(UncompromisedVerifier::class);
    $verifier->shouldReceive('verify')->andReturnTrue();
    $this->app->instance(UncompromisedVerifier::class, $verifier);
    $this->password = 'Fixture-Strong-1234!';
});

it('reserves both IDs at the PostgreSQL sequence level and protects the confirmation field', function () {
    $sequence = DB::selectOne("SELECT seqmin FROM pg_sequence WHERE seqrelid = pg_get_serial_sequence('public.users', 'id')::regclass");

    expect((int) $sequence->seqmin)->toBe(User::MANAGER_ID + 1);
    expect(Schema::hasColumn('users', 'manager_confirmed_at'))->toBeTrue();

    $user = User::factory()->create();
    expect($user->id)->toBeGreaterThan(User::MANAGER_ID)
        ->and($user->manager_confirmed_at)->toBeNull()
        ->and($user->isFillable('manager_confirmed_at'))->toBeFalse()
        ->and($user->isFillable('id'))->toBeFalse()
        ->and($user->toArray())->not->toHaveKey('manager_confirmed_at');

    $this->assertDatabaseMissing('users', ['id' => User::DEVELOPER_ID]);
    $this->assertDatabaseMissing('users', ['id' => User::MANAGER_ID]);

    // A database constraint must reject a privileged marker on any other ID.
    expect(fn () => DB::transaction(fn () => User::query()->whereKey($user->id)
        ->update(['manager_confirmed_at' => now()])))
        ->toThrow(QueryException::class);

    expect($user->fresh()->manager_confirmed_at)->toBeNull();
});

it('registers ordinary users without accepting forged reserved identity attributes', function () {
    $creator = app(CreateNewUser::class);
    $user = $creator->create([
        'username' => 'Public_User',
        'email' => 'PUBLIC@example.test',
        'password' => $this->password,
        'password_confirmation' => $this->password,
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now()->toDateTimeString(),
        'is_site_admin' => true,
    ])->refresh();

    expect($user->id)->toBeGreaterThan(User::MANAGER_ID)
        ->and($user->username)->toBe('public_user')
        ->and($user->email)->toBe('public@example.test')
        ->and($user->manager_confirmed_at)->toBeNull()
        ->and($user->is_site_admin)->toBeFalse()
        ->and(Hash::check($this->password, $user->password))->toBeTrue()
        ->and(app(BackendAccess::class)->isManager($user))->toBeFalse();

    $this->assertDatabaseMissing('users', ['id' => User::DEVELOPER_ID]);
    $this->assertDatabaseMissing('users', ['id' => User::MANAGER_ID]);
});

it('rolls back registration if a misconfigured sequence tries to allocate a reserved ID', function () {
    // Test-only DDL: RefreshDatabase rolls back the sequence alteration.
    DB::unprepared(<<<'SQL'
        DO $test_sequence$
        BEGIN
            EXECUTE format(
                'ALTER SEQUENCE %s MINVALUE 1 START WITH 1 RESTART WITH 2',
                pg_get_serial_sequence('public.users', 'id')::regclass
            );
        END;
        $test_sequence$;
        SQL);

    expect(fn () => app(CreateNewUser::class)->create([
        'username' => 'reserved_collision',
        'email' => 'collision@example.test',
        'password' => $this->password,
        'password_confirmation' => $this->password,
    ]))->toThrow(RuntimeException::class, 'The reserved account ID policy is not installed.');

    $this->assertDatabaseMissing('users', ['username' => 'reserved_collision']);
    $this->assertDatabaseMissing('users', ['id' => User::MANAGER_ID]);
});

it('creates the developer and ordinary accounts without consuming the manager ID', function () {
    $creator = app(CreateSiteAdministrator::class);
    $developer = $creator->create('developer_one', 'developer@example.test', $this->password, $this->password);
    $ordinary = $creator->create('ordinary_one', 'ordinary@example.test', $this->password, $this->password);

    expect($developer->id)->toBe(User::DEVELOPER_ID)
        ->and($ordinary->id)->toBeGreaterThan(User::MANAGER_ID)
        ->and($ordinary->manager_confirmed_at)->toBeNull()
        ->and($ordinary->is_site_admin)->toBeFalse();

    $this->assertDatabaseMissing('users', ['id' => User::MANAGER_ID]);
});

it('requires a verified developer before creating or confirming a manager', function () {
    $creator = app(CreateSiteAdministrator::class);

    expect(fn () => $creator->createManager('manager_one', 'manager@example.test', $this->password, $this->password))
        ->toThrow(RuntimeException::class, 'A verified reserved developer account is required first.');

    User::factory()->unverified()->create(['id' => User::DEVELOPER_ID]);
    User::factory()->create([
        'id' => User::MANAGER_ID,
        'username' => 'existing_manager',
        'email' => 'existing@example.test',
    ]);

    expect(fn () => $creator->confirmManager('existing_manager', 'existing@example.test'))
        ->toThrow(RuntimeException::class, 'A verified reserved developer account is required first.');
    expect(User::query()->findOrFail(User::MANAGER_ID)->manager_confirmed_at)->toBeNull();
});

it('creates the manager only through explicit provisioning and requires email verification', function () {
    User::factory()->create(['id' => User::DEVELOPER_ID]);
    $creator = app(CreateSiteAdministrator::class);
    $access = app(BackendAccess::class);

    expect(fn () => $creator->createManager('manager_one', 'manager@example.test', 'weak', 'weak'))
        ->toThrow(ValidationException::class);

    $manager = $creator->createManager('Manager_One', 'MANAGER@example.test', $this->password, $this->password)->refresh();

    expect($manager->id)->toBe(User::MANAGER_ID)
        ->and($manager->username)->toBe('manager_one')
        ->and($manager->manager_confirmed_at)->not->toBeNull()
        ->and($manager->email_verified_at)->toBeNull()
        ->and($manager->backend_role_id)->toBeNull()
        ->and($manager->is_site_admin)->toBeFalse()
        ->and(Hash::check($this->password, $manager->password))->toBeTrue()
        ->and($access->isManager($manager))->toBeFalse();

    $manager->markEmailAsVerified();
    expect($access->isManager($manager))->toBeTrue()
        ->and($access->isDeveloper($manager))->toBeFalse();

    expect(fn () => $creator->createManager('another_manager', 'another@example.test', $this->password, $this->password))
        ->toThrow(ValidationException::class);

    expect(User::query()->findOrFail(User::MANAGER_ID)->username)->toBe('manager_one');
    $this->assertDatabaseMissing('users', ['username' => 'another_manager']);
});

it('does not automatically elevate an existing ID 2 and requires matching verified ownership', function () {
    User::factory()->create(['id' => User::DEVELOPER_ID]);
    $manager = User::factory()->unverified()->create([
        'id' => User::MANAGER_ID,
        'username' => 'existing_manager',
        'email' => 'existing@example.test',
    ]);
    $creator = app(CreateSiteAdministrator::class);
    $access = app(BackendAccess::class);

    expect($access->isManager($manager))->toBeFalse();

    expect(fn () => $creator->confirmManager('existing_manager', 'existing@example.test'))
        ->toThrow(ValidationException::class);

    $manager->markEmailAsVerified();
    expect($access->isManager($manager))->toBeFalse();

    foreach ([
        ['wrong_account', 'existing@example.test'],
        ['existing_manager', 'wrong@example.test'],
    ] as [$username, $email]) {
        expect(fn () => $creator->confirmManager($username, $email))
            ->toThrow(ValidationException::class);
    }

    expect($manager->fresh()->manager_confirmed_at)->toBeNull();

    $confirmed = $creator->confirmManager('EXISTING_MANAGER', 'EXISTING@example.test')->refresh();
    expect($confirmed->id)->toBe($manager->id)
        ->and($confirmed->password)->toBe($manager->password)
        ->and($access->isManager($manager))->toBeTrue();

    $timestamp = $confirmed->manager_confirmed_at->toISOString();
    $again = $creator->confirmManager('existing_manager', 'existing@example.test')->refresh();
    expect($again->manager_confirmed_at->toISOString())->toBe($timestamp);
});

it('keeps manager identity isolated by site and does not open developer routes', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);

    $developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $manager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now(),
    ]);
    $role = BackendRole::query()->where('name', '经理')->sole();
    $ordinary = User::factory()->create(['backend_role_id' => $role->id]);
    $access = app(BackendAccess::class);

    expect($access->isManager($developer))->toBeFalse()
        ->and($access->isManager($manager))->toBeTrue()
        ->and($access->isManager($ordinary))->toBeFalse()
        ->and(Gate::forUser($manager)->allows($module.'.manager'))->toBeTrue()
        ->and(Gate::forUser($ordinary)->allows($module.'.manager'))->toBeFalse()
        ->and(Gate::forUser($manager)->allows($module.'.developer'))->toBeFalse()
        ->and(Gate::forUser($manager)->allows($module.'.admin'))->toBeFalse()
        ->and(Gate::forUser($developer)->allows($module.'.developer'))->toBeTrue();

    foreach (array_diff(['shop', 'stock', 'recipe'], [$module]) as $other) {
        expect(Gate::forUser($manager)->allows($other.'.manager'))->toBeFalse();
    }

    // The manager can list, create and view roles, but not access developer pages.
    $base = 'https://'.$module.'.laravel.backend';
    $this->actingAs($manager)->get($base.'/roles')->assertOk();
    $this->get($base.'/roles/'.$role->id)->assertOk()->assertDontSee('保存权限');
    $this->get($base.'/server-status')->assertForbidden();
    $this->actingAs($ordinary)->get($base.'/roles')->assertForbidden();
    $this->post($base.'/roles', ['name' => 'forged-role'])->assertForbidden();
    $this->actingAs($developer)->get($base.'/roles')->assertOk();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects forged in-memory identity and stale verification or confirmation', function () {
    $access = app(BackendAccess::class);
    $manager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now(),
    ]);
    $ordinary = User::factory()->create();
    $unsaved = new User;
    $unsaved->forceFill(['id' => User::MANAGER_ID, 'manager_confirmed_at' => now(), 'email_verified_at' => now()]);

    expect($access->isManager($unsaved))->toBeFalse();
    $ordinary->forceFill(['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]);
    expect($access->isManager($ordinary))->toBeFalse();

    expect($access->isManager($manager))->toBeTrue();
    User::query()->whereKey(User::MANAGER_ID)->update(['email_verified_at' => null]);
    expect($access->isManager($manager))->toBeFalse();

    User::query()->whereKey(User::MANAGER_ID)->update(['email_verified_at' => now(), 'manager_confirmed_at' => null]);
    expect($access->isManager($manager))->toBeFalse();

    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => now()]);
    expect($access->isManager($manager))->toBeTrue();

    User::query()->whereKey(User::MANAGER_ID)->delete();
    expect($access->isManager($manager))->toBeFalse();

    $replacement = User::factory()->create();
    expect($replacement->id)->toBeGreaterThan(User::MANAGER_ID)
        ->and($access->isManager($replacement))->toBeFalse();
});

it('preserves existing accounts and never lowers the sequence during migration rollback and reapplication', function () {
    $legacy = User::factory()->create(['id' => User::MANAGER_ID]);
    $higher = User::factory()->create();
    $migration = require database_path('common/migrations/2026_12_28_235901_reserve_fixed_manager_identity.php');

    $migration->down();
    expect(Schema::hasColumn('users', 'manager_confirmed_at'))->toBeFalse();
    $migration->up();

    expect($legacy->fresh()->manager_confirmed_at)->toBeNull()
        ->and($legacy->fresh()->email)->toBe($legacy->email)
        ->and(User::factory()->create()->id)->toBeGreaterThan($higher->id)
        ->and(app(BackendAccess::class)->isManager($legacy))->toBeFalse();
});

it('rejects manager provisioning against an unselected site database', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $creator = app(CreateSiteAdministrator::class);

    expect(fn () => $creator->createManager('manager_one', 'manager@example.test', $this->password, $this->password))
        ->toThrow(RuntimeException::class);
    expect(fn () => $creator->confirmManager('manager_one', 'manager@example.test'))
        ->toThrow(RuntimeException::class);

    $this->assertDatabaseMissing('users', ['id' => User::MANAGER_ID]);
});

it('refuses noninteractive manager provisioning', function () {
    $this->artisan('heji:manager:provision', ['--no-interaction' => true])
        ->expectsOutput('Interactive input is required.')
        ->assertFailed();
});

it('cancels manager creation without writing any account', function () {
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $creator->shouldNotReceive('createManager');
    $creator->shouldNotReceive('confirmManager');
    $this->app->instance(CreateSiteAdministrator::class, $creator);

    $this->artisan('heji:manager:provision')
        ->expectsConfirmation('Create reserved manager account #2 for shop.dev?', 'no')
        ->expectsOutput('Cancelled.')
        ->assertFailed();
});

it('uses explicit manager creation when ID 2 is empty', function () {
    $manager = new User;
    $manager->forceFill(['id' => User::MANAGER_ID]);
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $creator->shouldReceive('createManager')->once()
        ->with('manager_one', 'manager@example.test', $this->password, $this->password)
        ->andReturn($manager);
    $creator->shouldNotReceive('confirmManager');
    $this->app->instance(CreateSiteAdministrator::class, $creator);

    $this->artisan('heji:manager:provision')
        ->expectsConfirmation('Create reserved manager account #2 for shop.dev?', 'yes')
        ->expectsQuestion('Account', 'manager_one')
        ->expectsQuestion('Email', 'manager@example.test')
        ->expectsQuestion('Password (at least 16 characters)', $this->password)
        ->expectsQuestion('Confirm password', $this->password)
        ->expectsOutput('Manager account #2 created. Verify its email before using manager permissions.')
        ->doesntExpectOutputToContain($this->password)
        ->assertSuccessful();
});

it('requires explicit confirmation when ID 2 is already occupied', function (bool $confirm) {
    $manager = User::factory()->create(['id' => User::MANAGER_ID]);
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $creator->shouldNotReceive('createManager');

    if ($confirm) {
        $creator->shouldReceive('confirmManager')->once()->with($manager->username, $manager->email)->andReturn($manager);
    } else {
        $creator->shouldNotReceive('confirmManager');
    }
    $this->app->instance(CreateSiteAdministrator::class, $creator);

    $command = $this->artisan('heji:manager:provision')
        ->expectsConfirmation('Confirm the existing account #2 for shop.dev?', $confirm ? 'yes' : 'no');

    if ($confirm) {
        $command->expectsQuestion('Existing account username', $manager->username)
            ->expectsQuestion('Existing account email', $manager->email)
            ->expectsOutput('Existing verified account #2 confirmed as manager.')
            ->assertSuccessful();
    } else {
        $command->expectsOutput('Cancelled.')->assertFailed();
    }
})->with([true, false]);

it('does not leak connection details when manager provisioning fails', function () {
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andThrow(new RuntimeException('private connection details'));
    $creator->shouldNotReceive('createManager');
    $creator->shouldNotReceive('confirmManager');
    $this->app->instance(CreateSiteAdministrator::class, $creator);

    $this->artisan('heji:manager:provision')
        ->expectsOutput('Manager provisioning failed. Check the selected site, developer account and manager account requirements.')
        ->doesntExpectOutputToContain('private connection details')
        ->assertFailed();
});
