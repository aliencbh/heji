<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendCategory;
use App\common\Models\BackendRole;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->rolesUrl = 'https://shop.laravel.backend/roles';
    $this->developerRole = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
    $this->managerRole = BackendRole::query()->where('name', '经理')->sole();
    $this->businessRole = BackendRole::query()->where('name', '财务')->sole();
    $this->warehouseRole = BackendRole::query()->where('name', '仓库')->sole();
    $this->developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $this->manager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now(),
    ]);
    $this->legacy = User::factory()->create(['is_site_admin' => true]);
});

it('lists the nine active roles for verified global managers only on the matching backend', function (SiteProfile $profile, string $module, string $other, ?string $frontend) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles';
    $roleUrl = $url.'/'.$this->businessRole->id;
    $this->get($url)->assertRedirect($base.'/login');

    $this->actingAs($this->legacy)->get($url)->assertForbidden();
    $this->post($url, ['name' => '无权限'])->assertForbidden();
    $this->patch($roleUrl, ['pages' => []])->assertForbidden();
    $this->post($roleUrl.'/membership', ['username' => $this->legacy->username, 'operation' => 'assign'])->assertForbidden();
    $this->get($roleUrl.'/delete')->assertForbidden();
    $this->delete($roleUrl)->assertForbidden();
    $this->get($base.'/')->assertForbidden();

    $this->businessRole->update(['pages' => ['home']]);
    $this->legacy->forceFill(['backend_role_id' => $this->businessRole->id])->save();
    $this->get($base.'/')->assertOk()->assertDontSee('角色与页面权限');
    $this->get($url)->assertForbidden();

    $expected = ['开发员', '经理', '推广', '人事', '财务', '仓库', '物流', '清洁', '保安'];
    foreach ([$this->developer, $this->manager] as $actor) {
        $response = $this->actingAs($actor)->get($url)->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSee('角色与页面权限')
            ->assertSee('aria-current="page"', false)
            ->assertSeeInOrder($expected);
        expect($response->viewData('roles')->getCollection()->pluck('name')->all())->toBe($expected)
            ->and(BackendRole::query()->where('system_key', 'administrator')->exists())->toBeFalse();
        $this->get('https://'.$other.'.laravel.backend/roles')->assertNotFound();
        if ($frontend !== null) {
            $this->get('https://'.$frontend.'/roles')->assertNotFound();
        }
    }

    $this->actingAs($this->manager)->get($base.'/database-audit')->assertForbidden();
    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => null]);
    $this->get($url)->assertForbidden();
    $this->actingAs($this->developer);
    User::query()->whereKey(User::DEVELOPER_ID)->update(['email_verified_at' => null]);
    $this->get($url)->assertForbidden();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock', 'shop.laravel.frontend'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe', 'stock.laravel.frontend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop', null],
]);

it('creates roles and saves a controller-grouped permission list while validating input', function () {
    $this->actingAs($this->developer);
    foreach (['管理员', '开发员', '经理', '财务'] as $reservedOrDuplicate) {
        $this->from($this->rolesUrl)->post($this->rolesUrl, ['name' => $reservedOrDuplicate])
            ->assertRedirect($this->rolesUrl)->assertSessionHasErrors('name');
    }

    $name = '<em>客户运营</em>';
    $this->post($this->rolesUrl, ['name' => $name, 'system_key' => 'developer', 'pages' => ['home']])->assertStatus(303);
    $role = BackendRole::query()->where('name', $name)->sole();
    $url = $this->rolesUrl.'/'.$role->id;
    expect($role->system_key)->toBeNull()->and($role->pages)->toBe([]);

    $response = $this->get($url)->assertOk()->assertSeeInOrder(['ViewController', 'BackendCategoryController'])
        ->assertSee('data-select-group', false)->assertSee('name="pages[]"', false)->assertSee('name="_token"', false)
        ->assertSee('登录账号')->assertSee('name="username"', false)->assertDontSee('name="email"', false)
        ->assertSee('&lt;em&gt;客户运营&lt;/em&gt;', false)->assertDontSee($name, false)
        ->assertDontSee('value="roles.index"', false)->assertDontSee('value="developer"', false)
        ->assertDontSee('value="roles.permissions"', false)->assertDontSee('value="database-audit.index"', false);

    $revision = $response->viewData('permissionRevision');
    expect($revision)->toMatch('/\A[0-9a-f]{64}\z/');
    $this->from($url)->patch($url, ['pages' => ['home', 'home'], 'permission_revision' => $revision])
        ->assertSessionHasErrors('pages.0');
    $this->patchJson($url, ['pages' => ['x' => 'home'], 'permission_revision' => $revision])
        ->assertUnprocessable()->assertJsonValidationErrors('pages');
    $this->patchJson($url, ['pages' => ['developer', 'roles.index'], 'permission_revision' => $revision])
        ->assertUnprocessable()->assertJsonValidationErrors(['pages.0', 'pages.1']);
    $this->patchJson($url, ['pages' => ['categories.delete'], 'permission_revision' => $revision])
        ->assertUnprocessable()->assertJsonValidationErrors('pages');
    expect($role->fresh()->pages)->toBe([]);

    $selected = ['home', 'categories.index', 'categories.edit'];
    $this->patch($url, ['pages' => $selected, 'permission_revision' => $revision])->assertStatus(303)->assertRedirect($url);
    $response = $this->get($url)->assertOk();
    $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
    expect($html->querySelector('input[name="pages[]"][value="categories.edit"][checked]'))->not->toBeNull()
        ->and($html->querySelector('input[name="pages[]"][value="categories.delete"][checked]'))->toBeNull()
        ->and($role->fresh()->pages)->toBe($selected);

    $this->patchJson($url, ['pages' => [], 'permission_revision' => $revision])
        ->assertUnprocessable()->assertJsonValidationErrors('permission_revision');
    expect($role->fresh()->pages)->toBe($selected);
    $this->patch($url, ['permission_revision' => $response->viewData('permissionRevision')])->assertStatus(303);
    expect($role->fresh()->pages)->toBe([]);
    $this->get($this->rolesUrl.'/'.Str::ulid())->assertNotFound();
    $this->get($this->rolesUrl.'/invalid-id')->assertNotFound();
});

it('enforces each page permission on its link and every corresponding endpoint', function () {
    $this->actingAs($this->developer);
    $role = $this->businessRole;
    $roleUrl = $this->rolesUrl.'/'.$role->id;
    $role->update(['pages' => ['categories.index']]);
    $member = User::factory()->create();
    $this->post($roleUrl.'/membership', ['username' => Str::upper($member->username), 'operation' => 'assign'])->assertStatus(303);
    $category = BackendCategory::query()->create(['name' => '茶', 'active' => true]);
    $base = 'https://shop.laravel.backend';
    $categories = $base.'/categories';
    $row = $categories.'/'.$category->id;

    $this->actingAs($member)->get($categories)->assertOk()
        ->assertDontSee('新增分类')->assertDontSee('编辑分类 茶')->assertDontSee('删除分类 茶')->assertDontSee('下载 CSV')
        ->assertDontSee('当前账号')->assertDontSee('角色与页面权限');
    $this->post($categories.'/table', ['operation' => 'filter'])->assertStatus(303);
    $this->get($base.'/')->assertForbidden();
    $this->get($categories.'/create')->assertForbidden();
    $this->post($categories, ['name' => '面包', 'active' => true])->assertForbidden();
    $this->get($row.'/edit')->assertForbidden();
    $this->patch($row, ['name' => '奶茶', 'active' => true])->assertForbidden();
    $this->get($row.'/delete')->assertForbidden();
    $this->delete($row)->assertForbidden();
    $this->post($categories.'/download', ['operation' => 'selection'])->assertForbidden();

    $role->update(['pages' => ['home', 'categories.index', 'categories.create', 'categories.edit', 'categories.delete', 'categories.download']]);
    $this->get($base.'/')->assertOk();
    $this->get($categories)->assertOk()->assertSee('新增分类')->assertSee('编辑分类 茶')
        ->assertSee('删除分类 茶')->assertSee('下载 CSV');
    $this->get($categories.'/create')->assertOk();
    $this->post($categories, ['name' => '面包', 'active' => true])->assertStatus(303);
    $this->get($row.'/edit')->assertOk();
    $this->patch($row, ['name' => '奶茶', 'active' => true])->assertStatus(303);
    $this->post($categories.'/download', ['operation' => 'selection'])->assertDownload('categories.csv');
    $delete = $this->get($row.'/delete')->assertOk()->viewData('deleteUrl');
    $role->update(['pages' => ['home', 'categories.index']]);
    $this->delete($base.$delete)->assertForbidden();
    $role->update(['pages' => ['home', 'categories.index', 'categories.delete']]);
    $this->delete($base.$delete)->assertStatus(303);
    $this->assertModelMissing($category);
});

it('replaces and removes roles by login username and uses fresh database authorization', function () {
    $this->actingAs($this->developer);
    $member = User::factory()->create(['username' => 'member.ops-01']);
    $unverified = User::factory()->unverified()->create();
    $role = $this->businessRole;
    $warehouse = $this->warehouseRole;
    $role->update(['pages' => ['home']]);
    $warehouse->update(['pages' => []]);
    $roleUrl = $this->rolesUrl.'/'.$role->id.'/membership';
    $warehouseUrl = $this->rolesUrl.'/'.$warehouse->id.'/membership';

    $this->postJson($roleUrl, ['username' => '!', 'operation' => 'other'])
        ->assertUnprocessable()->assertJsonValidationErrors(['username', 'operation']);
    $this->postJson($roleUrl, ['email' => $member->email, 'operation' => 'assign'])
        ->assertUnprocessable()->assertJsonValidationErrors('username');
    foreach ([$unverified->username, $this->developer->username, $this->manager->username, 'unknown-account', $member->email, str_repeat('a', 65)] as $username) {
        $this->postJson($roleUrl, ['username' => $username, 'operation' => 'assign'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
    }
    expect($member->fresh()->backend_role_id)->toBeNull();

    // A historical flag does not make an account privileged or unmanageable.
    $this->post($roleUrl, ['username' => $this->legacy->username, 'operation' => 'assign'])->assertStatus(303);
    expect($this->legacy->fresh()->backend_role_id)->toBe($role->id)
        ->and(Gate::forUser($this->legacy)->allows('shop.backend.home'))->toBeTrue()
        ->and(Gate::forUser($this->legacy)->allows('shop.roles.manage'))->toBeFalse();
    $this->post($roleUrl, ['username' => $this->legacy->username, 'operation' => 'remove'])->assertStatus(303);
    expect($this->legacy->fresh()->backend_role_id)->toBeNull()
        ->and(Gate::forUser($this->legacy)->allows('shop.backend.home'))->toBeFalse();

    $data = ['username' => '  MEMBER.OPS-01  '];
    $this->post($roleUrl, $data + ['operation' => 'assign'])->assertStatus(303);
    expect($member->isFillable('backend_role_id'))->toBeFalse()
        ->and($member->fresh()->toArray())->not->toHaveKey('backend_role_id')
        ->and(Gate::forUser($member)->allows('shop.backend.home'))->toBeTrue()
        ->and(Gate::forUser($member)->allows('stock.backend.home'))->toBeFalse();
    $this->post($warehouseUrl, $data + ['operation' => 'assign'])->assertStatus(303);
    expect($member->fresh()->backend_role_id)->toBe($warehouse->id)
        ->and(Gate::forUser($member)->allows('shop.backend.home'))->toBeFalse();
    $this->postJson($roleUrl, $data + ['operation' => 'remove'])->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->post($warehouseUrl, $data + ['operation' => 'remove'])->assertStatus(303);
    expect($member->fresh()->backend_role_id)->toBeNull();
    $member->forceFill(['backend_role_id' => $this->developerRole->id, 'is_site_admin' => true]);
    expect(Gate::forUser($member)->allows('shop.developer'))->toBeFalse();
    User::query()->whereKey($this->developer->id)->update(['email_verified_at' => null]);
    expect(Gate::forUser($this->developer)->allows('shop.developer'))->toBeFalse();
});

it('protects system roles and requires a valid confirmation before deleting a role and revoking membership', function () {
    $developer = $this->developer;
    $this->actingAs($developer);
    $devUrl = $this->rolesUrl.'/'.$this->developerRole->id;
    $managerUrl = $this->rolesUrl.'/'.$this->managerRole->id;
    $this->get($devUrl)->assertOk()->assertDontSee('name="pages[]"', false);
    $this->patch($devUrl, ['pages' => ['home']])->assertForbidden();
    $this->post($devUrl.'/membership', ['username' => $this->legacy->username, 'operation' => 'assign'])->assertForbidden();
    $this->get($devUrl.'/delete')->assertForbidden();
    $this->get($managerUrl.'/delete')->assertForbidden();
    foreach ([$developer, $this->manager] as $reserved) {
        $this->postJson($managerUrl.'/membership', ['username' => $reserved->username, 'operation' => 'assign'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
    }
    $managerRevision = $this->get($managerUrl)->assertOk()->viewData('permissionRevision');
    $this->patch($managerUrl, ['pages' => ['home'], 'permission_revision' => $managerRevision])->assertStatus(303);
    expect($this->managerRole->fresh()->pages)->toBe(['home'])
        ->and(Gate::forUser($this->manager)->allows('shop.developer'))->toBeFalse()
        ->and(Gate::forUser($this->legacy)->allows('shop.backend.home'))->toBeFalse();

    $role = $this->businessRole;
    $role->update(['pages' => ['home']]);
    $member = User::factory()->create(['backend_role_id' => $role->id, 'is_role_admin' => true]);
    $url = $this->rolesUrl.'/'.$role->id;
    $base = 'https://shop.laravel.backend';
    $confirm = $this->get($url.'/delete')->assertOk()->assertSee('确认删除')->viewData('deleteUrl');
    $this->delete($url)->assertForbidden();
    $this->actingAs($this->legacy)->delete($base.$confirm)->assertForbidden();
    $this->actingAs($this->manager)->delete($base.$confirm)->assertForbidden();
    $this->actingAs($developer);
    config(['heji.profile' => SiteProfile::Shop->value]);
    $this->delete($base.$confirm)->assertForbidden();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->travel(11)->minutes();
    try {
        $this->delete($base.$confirm)->assertForbidden();
    } finally {
        $this->travelBack();
    }

    foreach ([$this->developerRole, $this->managerRole] as $protectedRole) {
        $forged = URL::temporarySignedRoute('shop.backend.roles.destroy', now()->addMinute(), [
            'role' => $protectedRole->id, 'confirmed_by' => $developer->id, 'confirmed_profile' => 'shop.dev',
            'deletion_revision' => str_repeat('0', 64),
        ], absolute: false);
        $this->delete($base.$forged)->assertForbidden();
        $this->assertModelExists($protectedRole);
    }

    // A valid signature becomes stale when the underlying role changes.
    $role->update(['pages' => ['home', 'categories.index']]);
    $this->delete($base.$confirm)->assertStatus(409);
    $this->assertModelExists($role);
    expect($member->fresh()->backend_role_id)->toBe($role->id);
    $confirm = $this->get($url.'/delete')->assertOk()->viewData('deleteUrl');
    $this->delete($base.$confirm)->assertStatus(303)->assertRedirect($this->rolesUrl);
    $this->assertModelMissing($role);
    $this->assertModelExists($member);
    expect($member->fresh()->backend_role_id)->toBeNull()
        ->and($member->fresh()->is_role_admin)->toBeFalse()
        ->and(Gate::forUser($member)->allows('shop.backend.home'))->toBeFalse();
    $this->delete($base.$confirm)->assertNotFound();
});

it('reapplies the administrator retirement migration and preserves users without restoring retired access', function () {
    // Do not roll the initial role migration back out of order: later security
    // migrations depend on its schema. Exercise the current retirement upgrade
    // with legacy data inside the isolated RefreshDatabase test transaction.
    $retired = new BackendRole;
    $retired->forceFill([
        'name' => '管理员',
        'system_key' => 'administrator',
        'pages' => ['home', 'categories.index'],
    ])->save();
    $explicit = User::factory()->create(['backend_role_id' => $retired->id]);
    $this->businessRole->update(['pages' => ['home', 'categories.index']]);
    $member = User::factory()->create([
        'backend_role_id' => $this->businessRole->id,
        'is_role_admin' => true,
        'is_site_admin' => true,
    ]);
    $usersBefore = User::query()->orderBy('id')->pluck('email', 'id')->all();
    $rolesBefore = BackendRole::query()->where('id', '<>', $retired->id)->orderBy('id')->pluck('name', 'id')->all();

    $migration = require database_path('common/migrations/2026_12_28_235900_retire_builtin_administrator_role.php');
    $migration->up();
    $migration->up();

    expect(Schema::hasTable('backend_roles'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'backend_role_id'))->toBeTrue()
        ->and(BackendRole::query()->count())->toBe(9)
        ->and(BackendRole::query()->orderBy('id')->pluck('name', 'id')->all())->toBe($rolesBefore)
        ->and(User::query()->orderBy('id')->pluck('email', 'id')->all())->toBe($usersBefore)
        ->and(User::query()->where('is_site_admin', true)->exists())->toBeFalse()
        ->and($explicit->fresh()->backend_role_id)->toBeNull()
        ->and($this->legacy->fresh()->backend_role_id)->toBeNull()
        ->and($member->fresh()->backend_role_id)->toBe($this->businessRole->id)
        ->and($member->fresh()->is_role_admin)->toBeTrue();
    $this->assertModelMissing($retired);
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
    expect(BackendRole::query()->where('system_key', 'administrator')->exists())->toBeFalse();

    foreach ([$explicit, $this->legacy] as $account) {
        $this->actingAs($account)->get('https://shop.laravel.backend/categories')->assertForbidden();
    }
    $this->actingAs($member)->get('https://shop.laravel.backend/categories')->assertOk();
    $this->actingAs($this->developer)->get($this->rolesUrl)->assertOk();
    $this->actingAs($this->manager)->get($this->rolesUrl)->assertOk();
    $this->get('https://shop.laravel.backend/database-audit')->assertForbidden();
});
