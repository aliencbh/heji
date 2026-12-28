<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendPages;
use App\common\Services\RolePermissions;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);

    $this->developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $this->manager = User::factory()->create(['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]);
    $this->role = BackendRole::query()->where('name', '财务')->sole();
    $this->otherRole = BackendRole::query()->where('name', '仓库')->sole();
    $this->role->update(['pages' => ['home', 'categories.index', 'categories.edit']]);
    $this->otherRole->update(['pages' => ['home']]);

    $this->admin = User::factory()->create([
        'backend_role_id' => $this->role->id, 'is_role_admin' => true,
    ]);
    $this->secondAdmin = User::factory()->create([
        'backend_role_id' => $this->role->id, 'is_role_admin' => true,
    ]);
    $this->ordinary = User::factory()->create(['backend_role_id' => $this->role->id]);
    $this->editor = app(RolePermissions::class);
    $this->base = 'https://shop.laravel.backend';
    $this->url = $this->base.'/roles/'.$this->role->id;
});

it('allows the developer and manager to grant business permissions on each backend without opening membership management', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles/'.$this->role->id;
    $ability = $module.'.roles.permissions';

    foreach ([$this->developer, $this->manager] as $actor) {
        expect(Gate::forUser($actor)->allows($ability, [$this->role->id]))->toBeTrue()
            ->and($this->editor->allowed($actor, $module, $this->role->fresh()))->toBe(array_keys(BackendPages::labels()));

        $response = $this->actingAs($actor)->get($url)->assertOk()
            ->assertViewIs('common::backend.roles.edit')
            ->assertSee('保存权限')
            ->assertSee('value="categories.delete"', false)
            ->assertDontSee('value="roles.permissions"', false)
            ->assertDontSee('value="database-audit.index"', false);

        if ($actor->is($this->manager)) {
            $response->assertDontSee('分配此角色')->assertDontSee('已分配账号');
            expect($response->viewData('members'))->toBeNull();
        } else {
            $response->assertSee('分配此角色')->assertSee('已分配账号');
        }

        $selected = $actor->is($this->developer)
            ? ['home', 'categories.index', 'categories.create']
            : ['home', 'categories.index', 'categories.delete'];

        $this->patch($url, [
            'pages' => $selected,
            'permission_revision' => $response->viewData('permissionRevision'),
            'system_key' => BackendRole::DEVELOPER,
            'name' => '伪造角色',
            'is_role_admin' => true,
        ])->assertStatus(303)->assertRedirect($url)
            ->assertSessionHas('role_status', '已保存页面权限。');

        expect($this->role->fresh()->pages)->toBe($selected)
            ->and($this->role->fresh()->system_key)->toBeNull()
            ->and($this->role->fresh()->name)->toBe('财务')
            ->and($this->ordinary->fresh()->backend_role_id)->toBe($this->role->id);
    }

    $this->postJson($url.'/membership', ['operation' => 'remove', 'username' => $this->ordinary->username])
        ->assertForbidden();
    expect(Gate::forUser($this->ordinary)->allows($module.'.backend.categories.delete'))->toBeTrue();
    expect(Gate::forUser($this->manager)->allows($module.'.developer'))->toBeFalse();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('allows every scoped administrator to retain or revoke own grants but never restore or add them', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles/'.$this->role->id;
    $ability = $module.'.roles.permissions';

    foreach ([$this->admin, $this->secondAdmin] as $actor) {
        expect(Gate::forUser($actor)->allows($ability, [$this->role->id]))->toBeTrue()
            ->and(Gate::forUser($actor)->allows($ability, [$this->otherRole->id]))->toBeFalse();
    }

    $response = $this->actingAs($this->admin)->get($url)->assertOk()
        ->assertSee('保存权限')->assertSee('只能保留或取消当前已分配的权限')
        ->assertDontSee('分配此角色')->assertDontSee('已分配账号')
        ->assertDontSee('value="categories.delete"', false);
    $html = \Dom\HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
    $form = $html->querySelector('main form');
    expect($form)->not->toBeNull()
        ->and($form->querySelector('input[name="_token"]'))->not->toBeNull()
        ->and($form->querySelectorAll('input[name="pages[]"]')->length)->toBe(3)
        ->and($response->viewData('members'))->toBeNull();

    $revision = $response->viewData('permissionRevision');
    $this->patchJson($url, [
        'pages' => ['home', 'categories.index', 'categories.edit', 'categories.delete'],
        'permission_revision' => $revision,
    ])->assertForbidden();
    expect($this->role->fresh()->pages)->toBe(['home', 'categories.index', 'categories.edit']);

    $this->patch($url, [
        'pages' => ['home', 'categories.index'],
        'permission_revision' => $revision,
    ])->assertStatus(303);
    expect($this->role->fresh()->pages)->toBe(['home', 'categories.index'])
        ->and(Gate::forUser($this->ordinary)->allows($module.'.backend.categories.edit'))->toBeFalse();

    $response = $this->actingAs($this->secondAdmin)->get($url)->assertOk()
        ->assertDontSee('value="categories.edit"', false);
    $this->patchJson($url, [
        'pages' => ['home', 'categories.index', 'categories.edit'],
        'permission_revision' => $response->viewData('permissionRevision'),
    ])->assertForbidden();

    // The other administrator can independently narrow the remaining grants.
    $this->patch($url, [
        'pages' => ['home'],
        'permission_revision' => $response->viewData('permissionRevision'),
    ])->assertStatus(303);
    expect($this->role->fresh()->pages)->toBe(['home'])
        ->and($this->admin->fresh()->is_role_admin)->toBeTrue()
        ->and($this->secondAdmin->fresh()->is_role_admin)->toBeTrue()
        ->and($this->otherRole->fresh()->pages)->toBe(['home']);

    // A verified global manager may explicitly restore a business grant.
    $response = $this->actingAs($this->manager)->get($url)->assertOk();
    $this->patch($url, [
        'pages' => ['home', 'categories.index', 'categories.edit'],
        'permission_revision' => $response->viewData('permissionRevision'),
    ])->assertStatus(303);
    expect(Gate::forUser($this->ordinary)->allows($module.'.backend.categories.edit'))->toBeTrue();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('denies ordinary users cross-role requests cross-site requests and revoked identities', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles/'.$this->role->id;
    $payload = ['pages' => ['home'], 'permission_revision' => $this->editor->revision($this->role)];
    $before = $this->role->pages;

    $this->patchJson($url, $payload)->assertUnauthorized();
    $this->actingAs($this->ordinary)->patchJson($url, $payload)->assertForbidden();
    $this->get($url)->assertForbidden();

    $this->actingAs($this->admin)->patchJson($base.'/roles/'.$this->otherRole->id, $payload)->assertForbidden();
    foreach (array_diff(['shop', 'stock', 'recipe'], [$module]) as $other) {
        expect(Gate::forUser($this->admin)->allows($other.'.roles.permissions', [$this->role->id]))->toBeFalse();
        $this->patchJson('https://'.$other.'.laravel.backend/roles/'.$this->role->id, $payload)->assertNotFound();
    }

    User::query()->whereKey($this->admin->id)->update(['is_role_admin' => false]);
    $this->patchJson($url, $payload)->assertForbidden();
    $this->get($url)->assertForbidden();

    $this->actingAs($this->manager);
    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => null]);
    $this->patchJson($url, $payload)->assertForbidden();

    expect($this->role->fresh()->pages)->toBe($before)
        ->and($this->otherRole->fresh()->pages)->toBe(['home']);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects stale permission forms for every browser actor and requires a revision for delegated writes', function () {
    $old = $this->actingAs($this->admin)->get($this->url)->assertOk()->viewData('permissionRevision');
    $managerRevision = $this->actingAs($this->manager)->get($this->url)->assertOk()->viewData('permissionRevision');
    expect($old)->toBe($managerRevision);

    $this->patch($this->url, [
        'pages' => ['home', 'categories.index', 'categories.delete'],
        'permission_revision' => $managerRevision,
    ])->assertStatus(303);

    foreach ([$this->developer, $this->manager, $this->admin, $this->secondAdmin] as $actor) {
        $this->actingAs($actor)->patchJson($this->url, [
            'pages' => ['home'], 'permission_revision' => $old,
        ])->assertUnprocessable()->assertJsonValidationErrors('permission_revision');
    }

    foreach ([$this->manager, $this->admin] as $actor) {
        $this->actingAs($actor)->patchJson($this->url, ['pages' => ['home']])
            ->assertUnprocessable()->assertJsonValidationErrors('permission_revision');
        $this->patchJson($this->url, ['pages' => ['home'], 'permission_revision' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('permission_revision');
    }

    expect($this->role->fresh()->pages)->toBe(['home', 'categories.index', 'categories.delete'])
        ->and($this->editor->revision($this->role->fresh()))->not->toBe($old);
});

it('validates permission lists dependencies and reserved abilities without changing existing grants', function () {
    $revision = $this->editor->revision($this->role);
    $before = $this->role->pages;

    foreach ([$this->developer, $this->manager, $this->admin] as $actor) {
        $this->actingAs($actor);

        foreach (['roles.permissions', 'roles.create', 'server-status.index', 'database-backups.download', 'unknown.index'] as $permission) {
            $this->patchJson($this->url, [
                'pages' => [$permission], 'permission_revision' => $revision,
            ])->assertUnprocessable()->assertJsonValidationErrors('pages.0');
        }

        $this->patchJson($this->url, ['pages' => ['categories.edit'], 'permission_revision' => $revision])
            ->assertUnprocessable()->assertJsonValidationErrors('pages');
        $this->patchJson($this->url, ['pages' => ['home', 'home'], 'permission_revision' => $revision])
            ->assertUnprocessable()->assertJsonValidationErrors('pages.0');
        $this->patchJson($this->url, ['pages' => ['key' => 'home'], 'permission_revision' => $revision])
            ->assertUnprocessable()->assertJsonValidationErrors('pages');
        $this->patchJson($this->url, ['pages' => 'home', 'permission_revision' => $revision])
            ->assertUnprocessable()->assertJsonValidationErrors('pages');
    }

    expect($this->role->fresh()->pages)->toBe($before);
});

it('does not expose dormant legacy grants and allows a scoped administrator to clear the remaining grants', function () {
    $this->role->update(['pages' => ['home', 'categories.delete', 'roles.permissions', 'retired.index']]);
    $role = $this->role->fresh();

    expect($this->editor->allowed($this->admin, 'shop', $role))->toBe(['home']);
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertDontSee('value="categories.delete"', false)
        ->assertDontSee('value="roles.permissions"', false);

    $this->patchJson($this->url, [
        'pages' => ['categories.index', 'categories.delete'],
        'permission_revision' => $response->viewData('permissionRevision'),
    ])->assertForbidden();

    // No checked boxes is a valid intentional empty permission set.
    $this->patch($this->url, ['permission_revision' => $response->viewData('permissionRevision')])
        ->assertStatus(303);
    expect($this->role->fresh()->pages)->toBe([])
        ->and($this->admin->fresh()->is_role_admin)->toBeTrue();
    $this->get($this->url)->assertOk()->assertSee('暂无可调整的页面权限');
    $this->get($this->base.'/roles')->assertOk();
});

it('protects the fixed developer and manager roles and retains developer-only manager role editing', function () {
    $developerRole = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
    $managerRole = BackendRole::query()->where('name', '经理')->sole();

    $this->actingAs($this->manager);
    foreach ([$developerRole, $managerRole] as $role) {
        $url = $this->base.'/roles/'.$role->id;
        $this->get($url)->assertOk()->assertDontSee('保存权限');
        $this->patchJson($url, [
            'pages' => ['home'], 'permission_revision' => $this->editor->revision($role),
        ])->assertForbidden();
    }

    $this->actingAs($this->developer)->patchJson($this->base.'/roles/'.$developerRole->id, [
        'pages' => ['home'], 'permission_revision' => $this->editor->revision($developerRole),
    ])->assertForbidden();

    $url = $this->base.'/roles/'.$managerRole->id;
    $response = $this->get($url)->assertOk()->assertSee('保存权限');
    $this->patch($url, [
        'pages' => ['home'], 'permission_revision' => $response->viewData('permissionRevision'),
    ])->assertStatus(303);
    expect($managerRole->fresh()->pages)->toBe(['home']);
});

it('rechecks service authorization and revisions and never trusts a forged in-memory role administrator', function () {
    $payload = ['pages' => ['home'], 'permission_revision' => $this->editor->revision($this->role)];
    $this->ordinary->forceFill(['is_role_admin' => true, 'id' => $this->admin->id]);

    expect(fn () => $this->editor->allowed($this->ordinary, 'shop', $this->role))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $this->editor->save($this->ordinary, 'shop', $this->role->id, $payload))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $this->editor->save($this->manager, 'stock', $this->role->id, $payload))
        ->toThrow(AuthorizationException::class);

    $this->editor->save($this->manager, 'shop', $this->role->id, $payload);
    expect($this->role->fresh()->pages)->toBe(['home']);
    expect(fn () => $this->editor->save($this->admin, 'shop', $this->role->id, $payload))
        ->toThrow(ValidationException::class);
});

it('keeps the new permission editor gate out of the assignable permission catalog', function () {
    Route::patch('/test-role-permission-catalog/{role}', fn (): string => 'ok')
        ->middleware(['can:shop.backend.private-permission.index', 'can:shop.roles.permissions,role'])
        ->name('shop.backend.private-permission.index');

    expect(BackendPages::labels())->not->toHaveKey('roles.permissions')
        ->not->toHaveKey('private-permission.index');
});
