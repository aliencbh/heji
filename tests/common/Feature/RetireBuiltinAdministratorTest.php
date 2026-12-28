<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendAccess;
use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

function retiredAdministratorFixture(): BackendRole
{
    $role = new BackendRole;
    $role->forceFill([
        'name' => '管理员',
        'system_key' => 'administrator',
        'pages' => ['home', 'categories.index', 'roles.index'],
    ])->save();

    return $role;
}

function retirementDeveloperFixture(): User
{
    // Consume the next sequence value before explicitly reserving ID 1.
    $first = User::factory()->create();

    return $first->id === User::DEVELOPER_ID
        ? $first
        : User::factory()->create(['id' => User::DEVELOPER_ID]);
}

it('removes the seeded administrator while retaining all nine other roles', function () {
    expect(BackendRole::query()->count())->toBe(9)
        ->and(BackendRole::query()->where('system_key', 'administrator')->exists())->toBeFalse()
        ->and(BackendRole::query()->where('name', '管理员')->exists())->toBeFalse();

    foreach (['开发员', '经理', '推广', '人事', '财务', '仓库', '物流', '清洁', '保安'] as $name) {
        $this->assertDatabaseHas('backend_roles', ['name' => $name]);
    }
});

it('retires legacy grants idempotently without deleting users or unrelated memberships', function () {
    $developer = retirementDeveloperFixture();
    $retired = retiredAdministratorFixture();
    $manager = BackendRole::query()->where('name', '经理')->sole();
    $implicit = User::factory()->create(['is_site_admin' => true]);
    $explicit = User::factory()->create(['backend_role_id' => $retired->id]);
    $unrelated = User::factory()->create([
        'is_site_admin' => true,
        'backend_role_id' => $manager->id,
    ]);
    $developer->forceFill(['is_site_admin' => true])->save();
    $before = User::query()->orderBy('id')->pluck('email', 'id')->all();
    $rolesBefore = BackendRole::query()->where('id', '<>', $retired->id)->orderBy('id')->pluck('name', 'id')->all();

    $migration = require database_path('common/migrations/2026_12_28_235900_retire_builtin_administrator_role.php');
    $migration->up();
    $migration->up();

    expect(User::query()->orderBy('id')->pluck('email', 'id')->all())->toBe($before)
        ->and(User::query()->where('is_site_admin', true)->exists())->toBeFalse()
        ->and($implicit->fresh()->backend_role_id)->toBeNull()
        ->and($explicit->fresh()->backend_role_id)->toBeNull()
        ->and($unrelated->fresh()->backend_role_id)->toBe($manager->id)
        ->and(BackendRole::query()->orderBy('id')->pluck('name', 'id')->all())->toBe($rolesBefore)
        ->and(app(BackendAccess::class)->isDeveloper($developer))->toBeTrue();

    $this->assertModelMissing($retired);
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    expect(BackendRole::query()->where('system_key', 'administrator')->exists())->toBeFalse();
});

it('ignores old administrator flags and denies retired system roles on every backend', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $this->withoutVite();
    $developer = retirementDeveloperFixture();
    $retired = retiredAdministratorFixture();
    $manager = BackendRole::query()->where('name', '经理')->sole();
    $manager->update(['pages' => ['home', 'categories.index', 'roles.index']]);
    $implicit = User::factory()->create(['is_site_admin' => true]);
    $explicit = User::factory()->create(['backend_role_id' => $retired->id]);
    $member = User::factory()->create(['is_site_admin' => true, 'backend_role_id' => $manager->id]);
    $access = app(BackendAccess::class);
    $base = 'https://'.$module.'.laravel.backend';

    foreach ([$implicit, $explicit] as $user) {
        expect($access->isDeveloper($user))->toBeFalse()
            ->and($access->allows($user, 'home'))->toBeFalse()
            ->and($access->allows($user, 'roles.index'))->toBeFalse()
            ->and(Gate::forUser($user)->allows($module.'.admin'))->toBeFalse()
            ->and(Gate::forUser($user)->allows($module.'.developer'))->toBeFalse();

        $this->actingAs($user)->get($base.'/')->assertForbidden();
        $this->get($base.'/roles')->assertForbidden();
    }

    expect($access->allows($member, 'home'))->toBeTrue()
        ->and($access->allows($member, 'categories.index'))->toBeTrue()
        ->and($access->allows($member, 'categories.delete'))->toBeFalse()
        ->and($access->allows($member, 'roles.index'))->toBeFalse()
        ->and(Gate::forUser($member)->allows($module.'.admin'))->toBeFalse();

    $this->actingAs($member)->get($base.'/')->assertOk()
        ->assertDontSee('data-sidebar-group="developer"', false);
    $this->get($base.'/roles')->assertForbidden();

    expect(Gate::forUser($developer)->allows($module.'.developer'))->toBeTrue()
        ->and(Gate::forUser($developer)->allows($module.'.admin'))->toBeTrue();

    foreach (array_diff(['shop', 'stock', 'recipe'], [$module]) as $other) {
        expect(Gate::forUser($developer)->allows($other.'.developer'))->toBeFalse()
            ->and(Gate::forUser($developer)->allows($other.'.admin'))->toBeFalse();
    }

    // Stale model data and unverified accounts must not grant permissions.
    $member->forceFill(['email_verified_at' => now(), 'is_site_admin' => true]);
    User::query()->whereKey($member->id)->update(['email_verified_at' => null]);
    expect($access->allows($member, 'home'))->toBeFalse();

    $response = $this->actingAs($developer)->get($base.'/roles')->assertOk()
        ->assertSee('开发员')->assertDontSee('>管理员</span>', false);
    expect($response->viewData('roles')->getCollection()->pluck('name')->all())->not->toContain('管理员');
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('hides a retired role and rejects every direct role operation even before the migration', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $this->withoutVite();
    $developer = retirementDeveloperFixture();
    $retired = retiredAdministratorFixture();
    $member = User::factory()->create();
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles/'.$retired->id;

    $response = $this->actingAs($developer)->get($base.'/roles')
        ->assertOk()->assertDontSee('>管理员</span>', false);
    expect($response->viewData('roles')->getCollection()->pluck('name')->all())->not->toContain('管理员');

    $this->get($url)->assertNotFound();
    $this->patchJson($url, ['pages' => ['home']])->assertNotFound();
    $this->postJson($url.'/membership', [
        'username' => $member->username,
        'operation' => 'assign',
    ])->assertNotFound();
    $this->get($url.'/delete')->assertNotFound();

    $signed = URL::temporarySignedRoute(
        $module.'.backend.roles.destroy',
        now()->addMinutes(5),
        [
            'role' => $retired->id,
            'confirmed_by' => $developer->id,
            'confirmed_profile' => $profile->value,
        ],
        absolute: false,
    );
    $this->delete($base.$signed)->assertNotFound();

    $this->assertModelExists($retired);
    expect($member->fresh()->backend_role_id)->toBeNull();

    // Verify the retired name is reserved even after the row is removed.
    $retired->delete();
    $this->postJson($base.'/roles', ['name' => '管理员'])
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->assertDatabaseMissing('backend_roles', ['name' => '管理员']);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('keeps ordinary role management working and permits former administrators to be reassigned', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->withoutVite();
    $developer = retirementDeveloperFixture();
    $former = User::factory()->create(['is_site_admin' => true]);
    $base = 'https://shop.laravel.backend';

    $this->actingAs($developer)->post($base.'/roles', ['name' => '业务测试角色'])
        ->assertStatus(303);
    $role = BackendRole::query()->where('name', '业务测试角色')->sole();
    $url = $base.'/roles/'.$role->id;

    $this->patch($url, ['pages' => ['home']])->assertStatus(303);
    $this->post($url.'/membership', ['username' => $former->username, 'operation' => 'assign'])
        ->assertStatus(303);
    expect($former->fresh()->backend_role_id)->toBe($role->id)
        ->and(Gate::forUser($former)->allows('shop.backend.home'))->toBeTrue()
        ->and(Gate::forUser($former)->allows('shop.developer'))->toBeFalse();

    $this->get($url)->assertOk()
        ->assertSee('共 1 个账号')
        ->assertSee('data-confirm-role-removal="'.$former->username.'"', false);

    $this->postJson($url.'/membership', ['username' => 'missing-retired-account', 'operation' => 'assign'])
        ->assertUnprocessable()->assertJsonPath('errors.username.0', '找不到账号');

    $this->postJson($url.'/membership', ['username' => $developer->username, 'operation' => 'assign'])
        ->assertUnprocessable()->assertJsonValidationErrors('username');

    $this->post($url.'/membership', [
        'username' => $former->username,
        'account_id' => $former->id,
        'operation' => 'remove',
    ])->assertStatus(303);

    $this->assertModelExists($former);
    expect($former->fresh()->backend_role_id)->toBeNull()
        ->and(Gate::forUser($former)->allows('shop.backend.home'))->toBeFalse();

    $confirmation = $this->get($url.'/delete')->assertOk();
    $this->delete($base.$confirmation->viewData('deleteUrl'))->assertStatus(303);
    $this->assertModelMissing($role);
});

it('creates the reserved developer and subsequent ordinary accounts without administrator flags', function () {
    config(['heji.profile' => null]);
    $verifier = Mockery::mock(UncompromisedVerifier::class);
    $verifier->shouldReceive('verify')->andReturnTrue();
    $this->app->instance(UncompromisedVerifier::class, $verifier);
    $creator = app(CreateSiteAdministrator::class);
    $password = 'Fixture-Strong-1234!';

    $developer = $creator->create('First_Account', 'first@example.test', $password, $password)->refresh();
    $member = $creator->create('Second_Account', 'second@example.test', $password, $password)->refresh();

    expect($developer->id)->toBe(User::DEVELOPER_ID)
        ->and($member->id)->toBeGreaterThan(User::DEVELOPER_ID)
        ->and($developer->is_site_admin)->toBeFalse()
        ->and($member->is_site_admin)->toBeFalse()
        ->and($member->backend_role_id)->toBeNull()
        ->and($member->username)->toBe('second_account')
        ->and($member->email_verified_at)->toBeNull()
        ->and(Hash::check($password, $member->password))->toBeTrue();

    expect(fn () => $creator->create('Second_Account', 'other@example.test', $password, $password))
        ->toThrow(ValidationException::class);
    expect(fn () => $creator->create('Third_Account', 'SECOND@example.test', $password, $password))
        ->toThrow(ValidationException::class);
    expect(fn () => $creator->create('Third_Account', 'third@example.test', 'weak', 'weak'))
        ->toThrow(ValidationException::class);
    expect(User::query()->count())->toBe(2);

    config(['heji.profile' => SiteProfile::ShopDev->value]);
    expect(fn () => $creator->assertTarget())->toThrow(RuntimeException::class);
    expect(fn () => $creator->create('Third_Account', 'third@example.test', $password, $password))
        ->toThrow(RuntimeException::class);

    expect(Gate::forUser($developer)->allows('shop.developer'))->toBeFalse();
    $developer->markEmailAsVerified();
    $member->markEmailAsVerified();
    expect(Gate::forUser($developer)->allows('shop.developer'))->toBeTrue()
        ->and(Gate::forUser($member)->allows('shop.developer'))->toBeFalse()
        ->and(Gate::forUser($member)->allows('shop.admin'))->toBeFalse()
        ->and(Gate::forUser($member)->allows('shop.backend.home'))->toBeFalse();
});

it('retains the legacy creation command but refuses noninteractive execution', function () {
    $this->artisan('heji:admin:create', ['--no-interaction' => true])
        ->expectsOutput('Interactive input is required.')
        ->assertFailed();
});

it('cancels the legacy command without creating an account', function () {
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $creator->shouldNotReceive('create');
    $this->app->instance(CreateSiteAdministrator::class, $creator);

    $this->artisan('heji:admin:create')
        ->expectsConfirmation('Create an account for shop.dev? Account #1 is the reserved developer.', 'no')
        ->expectsOutput('Cancelled.')
        ->assertFailed();
});

it('reports the correct account type without printing credentials', function (int $id, string $message) {
    $user = new User;
    $user->forceFill(['id' => $id]);
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $creator->shouldReceive('create')->once()
        ->with('new_account', 'new@example.test', 'Fixture-Strong-1234!', 'Fixture-Strong-1234!')
        ->andReturn($user);
    $this->app->instance(CreateSiteAdministrator::class, $creator);

    $this->artisan('heji:admin:create')
        ->expectsConfirmation('Create an account for shop.dev? Account #1 is the reserved developer.', 'yes')
        ->expectsQuestion('Account', 'new_account')
        ->expectsQuestion('Email', 'new@example.test')
        ->expectsQuestion('Password (at least 16 characters)', 'Fixture-Strong-1234!')
        ->expectsQuestion('Confirm password', 'Fixture-Strong-1234!')
        ->doesntExpectOutputToContain('Fixture-Strong-1234!')
        ->expectsOutput($message)
        ->assertSuccessful();
})->with([
    'developer' => [User::DEVELOPER_ID, 'Reserved developer account created. Verify its email before accessing the backend.'],
    'ordinary' => [2, 'Account created. Verify its email and assign a business role before accessing the backend.'],
]);

it('does not leak errors from the legacy creation command', function () {
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andThrow(new RuntimeException('private connection details'));
    $creator->shouldNotReceive('create');
    $this->app->instance(CreateSiteAdministrator::class, $creator);

    $this->artisan('heji:admin:create')
        ->expectsOutput('Account creation failed. Check the selected site, account, email and password requirements.')
        ->doesntExpectOutputToContain('private connection details')
        ->assertFailed();
});
