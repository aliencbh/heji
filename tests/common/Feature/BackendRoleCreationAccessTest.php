<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendAccess;
use App\common\Services\BackendPages;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $this->manager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now(),
    ]);
    $this->ordinaryRole = BackendRole::query()->where('name', '经理')->sole();
    $this->ordinaryRole->update(['pages' => [
        'home', 'roles.index', 'roles.create', 'roles.edit', 'roles.delete',
        'roles.manage', 'database-audit.index', 'server-status.index',
    ]]);
    $this->ordinary = User::factory()->create([
        'backend_role_id' => $this->ordinaryRole->id,
        'is_site_admin' => true,
    ]);
});

it('gives the two reserved identities the creation gates only on the selected site', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $access = app(BackendAccess::class);

    foreach ([$this->developer, $this->manager] as $user) {
        expect(Gate::forUser($user)->allows($module.'.roles.manage'))->toBeTrue()
            ->and(Gate::forUser($user)->allows($module.'.roles.create'))->toBeTrue();

        foreach (array_diff(['shop', 'stock', 'recipe'], [$module]) as $other) {
            expect(Gate::forUser($user)->allows($other.'.roles.manage'))->toBeFalse()
                ->and(Gate::forUser($user)->allows($other.'.roles.create'))->toBeFalse();
        }
    }

    expect($access->allows($this->manager, 'home'))->toBeTrue()
        ->and($access->allows($this->manager, 'categories.index'))->toBeFalse()
        ->and($access->allows($this->manager, 'roles.create'))->toBeFalse()
        ->and(Gate::forUser($this->manager)->allows($module.'.developer'))->toBeFalse()
        ->and(Gate::forUser($this->ordinary)->allows($module.'.roles.manage'))->toBeFalse()
        ->and(Gate::forUser($this->ordinary)->allows($module.'.roles.create'))->toBeFalse()
        ->and(Gate::forUser($this->ordinary)->allows($module.'.backend.roles.create'))->toBeFalse();

    $this->assertDatabaseHas('users', ['id' => $this->manager->id, 'backend_role_id' => null]);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('shows role management in the workspace only to authorized identities', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';

    $this->actingAs($this->manager)->get($base.'/')
        ->assertOk()
        ->assertSee('href="/roles"', false)
        ->assertDontSee('data-sidebar-group="developer"', false);

    $response = $this->get($base.'/roles')
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('新增角色')
        ->assertSee('name="name"', false)
        ->assertSee('action="/roles"', false)
        ->assertSee('name="_token"', false)
        ->assertSee('经理')
        ->assertSee('查看权限')
        ->assertSee('aria-label="删除 ', false)
        ->assertDontSee('data-sidebar-group="developer"', false);

    // Check actual placement and the form, not just matching text.
    $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
    expect($html->querySelector('#backend-nav-workspace a[href="/roles"]'))->not->toBeNull()
        ->and($html->querySelector('#backend-nav-developer'))->toBeNull()
        ->and($html->querySelector('main form[method="POST"][action="/roles"] input[name="_token"]'))->not->toBeNull();

    $this->actingAs($this->developer)->get($base.'/roles')
        ->assertOk()
        ->assertSee('新增角色')
        ->assertSee('查看权限')
        ->assertSee('aria-label="删除 ', false)
        ->assertSee('data-sidebar-group="developer"', false);

    $this->actingAs($this->ordinary)->get($base.'/')
        ->assertOk()
        ->assertDontSee('href="/roles"', false)
        ->assertDontSee('新增角色')
        ->assertDontSee('角色与页面权限')
        ->assertDontSee('data-sidebar-group="developer"', false);
    $this->get($base.'/roles')->assertForbidden();
    $this->get($base.'/roles/'.$this->ordinaryRole->id)->assertForbidden();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('creates an empty ordinary role for the manager and developer without trusting forged privileges', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $before = BackendRole::query()->count();

    $payload = [
        'name' => '经理新增测试角色',
        'id' => $this->ordinaryRole->id,
        'system_key' => BackendRole::DEVELOPER,
        'pages' => ['home', 'roles.create', 'server-status.index'],
        'manager_confirmed_at' => now()->toDateTimeString(),
    ];

    $this->actingAs($this->manager)->post($base.'/roles', $payload)
        ->assertStatus(303)
        ->assertRedirect($base.'/roles')
        ->assertSessionHas('role_status', '已新增角色。');

    $created = BackendRole::query()->where('name', $payload['name'])->sole();
    expect($created->pages)->toBe([])
        ->and($created->system_key)->toBeNull()
        ->and($created->id)->not->toBe($this->ordinaryRole->id)
        ->and(BackendRole::query()->count())->toBe($before + 1);

    $this->get($base.'/roles')->assertOk()->assertSee($payload['name']);
    $this->get($base.'/roles/'.$created->id)->assertOk()->assertSee('保存权限')->assertSee('分配此角色');

    $response = $this->actingAs($this->developer)->post($base.'/roles', ['name' => '开发员新增测试角色'])
        ->assertStatus(303);
    $developerRole = BackendRole::query()->where('name', '开发员新增测试角色')->sole();
    $response->assertRedirect($base.'/roles/'.$developerRole->id);
    expect($developerRole->pages)->toBe([])
        ->and($developerRole->system_key)->toBeNull()
        ->and(BackendRole::query()->count())->toBe($before + 2);
    $this->get($base.'/roles/'.$developerRole->id)->assertOk();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('denies ordinary accounts and unauthenticated requests even with legacy permission values', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $before = BackendRole::query()->count();

    $this->get($base.'/roles')->assertRedirect($base.'/login');
    $this->postJson($base.'/roles', ['name' => 'unauthenticated-role'])->assertUnauthorized();

    $this->actingAs($this->ordinary)->postJson($base.'/roles', ['name' => 'forged-role'])
        ->assertForbidden();
    $this->get($base.'/roles')->assertForbidden();

    $other = User::factory()->create(['is_site_admin' => true]);
    $this->actingAs($other)->postJson($base.'/roles', ['name' => 'legacy-admin-role'])
        ->assertForbidden();

    expect(BackendRole::query()->count())->toBe($before);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects unconfirmed or unverified manager identity and checks revocation on the next request', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $base = 'https://shop.laravel.backend';
    $before = BackendRole::query()->count();

    $this->actingAs($this->manager)->get($base.'/roles')->assertOk();
    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => null]);

    $this->get($base.'/roles')->assertForbidden();
    $this->postJson($base.'/roles', ['name' => 'revoked-manager-role'])->assertForbidden();

    User::query()->whereKey(User::MANAGER_ID)->update([
        'manager_confirmed_at' => now(),
        'email_verified_at' => null,
    ]);
    $this->actingAs($this->manager->fresh())->postJson($base.'/roles', ['name' => 'unverified-manager-role'])
        ->assertForbidden();

    expect(BackendRole::query()->count())->toBe($before);
});

it('does not open permission mutations fixed-role deletion or developer pages to the manager', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $role = $this->ordinaryRole;
    $url = $base.'/roles/'.$role->id;
    $before = $role->pages;

    $this->actingAs($this->manager)->get($url)->assertOk()->assertDontSee('保存权限');
    $this->patchJson($url, ['pages' => ['home']])->assertForbidden();
    $this->postJson($url.'/membership', [
        'username' => $this->ordinary->username,
        'operation' => 'remove',
        'account_id' => $this->ordinary->id,
    ])->assertForbidden();
    $this->get($url.'/delete')->assertForbidden();

    $signed = URL::temporarySignedRoute($module.'.backend.roles.destroy', now()->addMinutes(5), [
        'role' => $role->id,
        'confirmed_by' => $this->manager->id,
        'confirmed_profile' => $profile->value,
    ], absolute: false);
    $this->delete($base.$signed)->assertForbidden();

    foreach (['database-audit', 'error-logs', 'test-logs', 'database-backups', 'server-status'] as $path) {
        $this->get($base.'/'.$path)->assertForbidden();
    }

    $this->assertModelExists($role);
    expect($role->fresh()->pages)->toBe($before)
        ->and($this->ordinary->fresh()->backend_role_id)->toBe($role->id);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects invalid duplicate and retired role names and escapes user-provided role names', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $url = 'https://shop.laravel.backend/roles';
    $before = BackendRole::query()->count();
    $this->actingAs($this->manager);

    foreach (['', '   ', str_repeat('a', 61), '管理员', '开发员', '经理', ['invalid']] as $name) {
        $this->postJson($url, ['name' => $name])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    expect(BackendRole::query()->count())->toBe($before);

    $name = '<script>alert(1)</script>';
    $this->post($url, ['name' => $name])->assertStatus(303)->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee($name)->assertDontSee($name, false);
    $this->postJson($url, ['name' => $name])->assertUnprocessable()->assertJsonValidationErrors('name');
    expect(BackendRole::query()->count())->toBe($before + 1);
});

it('never includes privileged role-management gates in the assignable permission catalog', function () {
    Route::get('/test-privileged-role-management', fn (): string => 'ok')
        ->middleware(['can:shop.backend.privileged-report.index', 'can:shop.roles.manage'])
        ->name('shop.backend.privileged-report.index');
    Route::post('/test-privileged-role-creation', fn (): string => 'ok')
        ->middleware(['can:stock.roles.create', 'can:stock.backend.privileged-create.index'])
        ->name('stock.backend.privileged-create.index');

    $labels = BackendPages::labels();
    foreach ([
        'roles.index', 'roles.create', 'roles.edit', 'roles.delete', 'roles.manage',
        'privileged-report.index', 'privileged-create.index',
    ] as $permission) {
        expect($labels)->not->toHaveKey($permission);
    }

    expect(BackendPages::pages())->not->toHaveKey('roles');
});

it('rejects cross-site role requests even for the reserved manager', function (SiteProfile $profile, string $module, string $other) {
    config(['heji.profile' => $profile->value]);
    $before = BackendRole::query()->count();
    $this->actingAs($this->manager)->get('https://'.$other.'.laravel.backend/roles')->assertNotFound();
    $this->postJson('https://'.$other.'.laravel.backend/roles', ['name' => 'cross-site-role'])
        ->assertNotFound();
    expect(BackendRole::query()->count())->toBe($before);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('converts a uniqueness conflict during insertion into a validation error and rolls back', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $name = 'concurrent-role-name';
    $before = BackendRole::query()->count();

    // Deterministically introduce a conflicting row after request validation.
    // Both inserts are inside the transaction; neither may survive failure.
    Event::listen('eloquent.creating: '.BackendRole::class, function (BackendRole $role) use ($name): void {
        if ($role->name !== $name) {
            return;
        }

        DB::table('backend_roles')->insert([
            'id' => strtolower((string) Str::ulid()),
            'name' => $name,
            'system_key' => null,
            'pages' => json_encode([], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->actingAs($this->manager)
        ->postJson('https://shop.laravel.backend/roles', ['name' => $name])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', '角色名称已存在。');

    expect(BackendRole::query()->count())->toBe($before);
    $this->assertDatabaseMissing('backend_roles', ['name' => $name]);
});
