<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendCategory;
use App\common\Models\BackendRole;
use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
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
    $this->adminRole = BackendRole::query()->where('system_key', BackendRole::ADMINISTRATOR)->sole();
    $this->administrator = User::factory()->create();
    $this->administrator->forceFill(['is_site_admin' => true])->save();
});

function backendRoleDeveloper(BackendRole $role): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_site_admin' => true, 'backend_role_id' => $role->id])->save();

    return $user;
}

it('lists the ten roles only for a verified developer on the matching backend', function (SiteProfile $profile, string $module, string $other, ?string $frontend) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/roles';
    $this->get($url)->assertRedirect('https://'.$module.'.laravel.backend/login');
    $this->actingAs($this->administrator)->get($url)->assertForbidden();
    $this->post($url, ['name' => '无权限'])->assertForbidden();
    $this->patch($url.'/'.$this->adminRole->id, ['pages' => []])->assertForbidden();
    $this->post($url.'/'.$this->adminRole->id.'/membership', ['username' => $this->administrator->username, 'operation' => 'assign'])->assertForbidden();
    $this->get($url.'/'.$this->adminRole->id.'/delete')->assertForbidden();
    $this->delete($url.'/'.$this->adminRole->id)->assertForbidden();
    $this->get('https://'.$module.'.laravel.backend/')->assertOk()->assertDontSee('角色与页面权限');

    $developer = backendRoleDeveloper($this->developerRole);
    $this->actingAs($developer)->get($url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('角色与页面权限')->assertSee('aria-current="page"', false)
        ->assertSeeInOrder(['开发员', '管理员', '经理', '推广', '人事', '财务', '仓库', '物流', '清洁', '保安']);
    $this->get('https://'.$other.'.laravel.backend/roles')->assertNotFound();
    if ($frontend !== null) {
        $this->get('https://'.$frontend.'/roles')->assertNotFound();
    }

    User::query()->whereKey($developer->id)->update(['email_verified_at' => null]);
    $this->get($url)->assertForbidden();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock', 'shop.laravel.frontend'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe', 'stock.laravel.frontend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop', null],
]);

it('creates roles and saves a controller-grouped permission list while validating input', function () {
    $this->actingAs(backendRoleDeveloper($this->developerRole));
    $this->from($this->rolesUrl)->post($this->rolesUrl, ['name' => '管理员'])
        ->assertRedirect($this->rolesUrl)->assertSessionHasErrors('name');

    $name = '<em>客户运营</em>';
    $this->post($this->rolesUrl, ['name' => $name, 'system_key' => 'developer', 'pages' => ['home']])->assertStatus(303);
    $role = BackendRole::query()->where('name', $name)->sole();
    $url = $this->rolesUrl.'/'.$role->id;
    expect($role->system_key)->toBeNull()->and($role->pages)->toBe([]);

    $this->get($url)->assertOk()->assertSeeInOrder(['ViewController', 'BackendCategoryController'])
        ->assertSee('data-select-group', false)->assertSee('name="pages[]"', false)->assertSee('name="_token"', false)
        ->assertSee('登录账号')->assertSee('name="username"', false)->assertDontSee('name="email"', false)
        ->assertSee('&lt;em&gt;客户运营&lt;/em&gt;', false)->assertDontSee($name, false)
        ->assertDontSee('value="roles.index"', false)->assertDontSee('value="developer"', false);
    $this->from($url)->patch($url, ['pages' => ['home', 'home']])->assertSessionHasErrors('pages.0');
    $this->patchJson($url, ['pages' => ['x' => 'home']])->assertUnprocessable()->assertJsonValidationErrors('pages');
    $this->patchJson($url, ['pages' => ['developer', 'roles.index']])->assertUnprocessable()->assertJsonValidationErrors(['pages.0', 'pages.1']);
    $this->patchJson($url, ['pages' => ['categories.delete']])->assertUnprocessable()->assertJsonValidationErrors('pages');
    expect($role->fresh()->pages)->toBe([]);

    $this->patch($url, ['pages' => ['home', 'categories.index', 'categories.edit']])->assertStatus(303)->assertRedirect($url);
    $this->get($url)->assertOk()->assertSee('value="categories.edit" checked', false)
        ->assertDontSee('value="categories.delete" checked', false);
    expect($role->fresh()->pages)->toBe(['home', 'categories.index', 'categories.edit']);
    $this->patch($url)->assertStatus(303);
    expect($role->fresh()->pages)->toBe([]);
    $this->get($this->rolesUrl.'/'.Str::ulid())->assertNotFound();
    $this->get($this->rolesUrl.'/invalid-id')->assertNotFound();
});

it('enforces each page permission on its link and every corresponding endpoint', function () {
    $this->actingAs(backendRoleDeveloper($this->developerRole));
    $role = BackendRole::query()->where('name', '经理')->sole();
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
    $developer = backendRoleDeveloper($this->developerRole);
    $this->actingAs($developer);
    $member = User::factory()->create(['username' => 'member.ops-01']);
    $unverified = User::factory()->unverified()->create();
    $manager = BackendRole::query()->where('name', '经理')->sole();
    $warehouse = BackendRole::query()->where('name', '仓库')->sole();
    $manager->update(['pages' => ['home']]);
    $managerUrl = $this->rolesUrl.'/'.$manager->id.'/membership';
    $warehouseUrl = $this->rolesUrl.'/'.$warehouse->id.'/membership';
    $this->postJson($managerUrl, ['username' => '!', 'operation' => 'other'])
        ->assertUnprocessable()->assertJsonValidationErrors(['username', 'operation']);
    $this->postJson($managerUrl, ['email' => $member->email, 'operation' => 'assign'])
        ->assertUnprocessable()->assertJsonValidationErrors('username');

    foreach ([$unverified->username, $this->administrator->username, 'unknown-account', $member->email, str_repeat('a', 65)] as $username) {
        $this->postJson($managerUrl, ['username' => $username, 'operation' => 'assign'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    expect($member->fresh()->backend_role_id)->toBeNull();
    $data = ['username' => '  MEMBER.OPS-01  '];
    $this->post($managerUrl, $data + ['operation' => 'assign'])->assertStatus(303);
    expect($member->isFillable('backend_role_id'))->toBeFalse()
        ->and($member->fresh()->toArray())->not->toHaveKey('backend_role_id')
        ->and(Gate::forUser($member)->allows('shop.backend.home'))->toBeTrue()
        ->and(Gate::forUser($member)->allows('stock.backend.home'))->toBeFalse();
    $this->post($warehouseUrl, $data + ['operation' => 'assign'])->assertStatus(303);
    expect($member->fresh()->backend_role_id)->toBe($warehouse->id)
        ->and(Gate::forUser($member)->allows('shop.backend.home'))->toBeFalse();
    $this->postJson($managerUrl, $data + ['operation' => 'remove'])->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->post($warehouseUrl, $data + ['operation' => 'remove'])->assertStatus(303);
    expect($member->fresh()->backend_role_id)->toBeNull();

    $member->forceFill(['backend_role_id' => $this->developerRole->id, 'is_site_admin' => true]);
    expect(Gate::forUser($member)->allows('shop.developer'))->toBeFalse();
    User::query()->whereKey($developer->id)->update(['is_site_admin' => false]);
    expect(Gate::forUser($developer)->allows('shop.developer'))->toBeFalse();
});

it('protects system roles and requires a valid confirmation before deleting a role and revoking membership', function () {
    $developer = backendRoleDeveloper($this->developerRole);
    $this->actingAs($developer);
    $devUrl = $this->rolesUrl.'/'.$this->developerRole->id;
    $adminUrl = $this->rolesUrl.'/'.$this->adminRole->id;
    $this->get($devUrl)->assertOk()->assertDontSee('name="pages[]"', false);
    $this->patch($devUrl, ['pages' => ['home']])->assertForbidden();
    $this->post($devUrl.'/membership', ['username' => $this->administrator->username, 'operation' => 'assign'])->assertForbidden();
    $this->get($devUrl.'/delete')->assertForbidden();
    $this->get($adminUrl.'/delete')->assertForbidden();
    $this->patch($adminUrl, ['pages' => ['home']])->assertStatus(303);
    expect(Gate::forUser($this->administrator)->allows('shop.backend.home'))->toBeTrue()
        ->and(Gate::forUser($this->administrator)->allows('shop.backend.categories.index'))->toBeFalse();

    $role = BackendRole::query()->where('name', '经理')->sole();
    $member = User::factory()->create(['backend_role_id' => $role->id]);
    $url = $this->rolesUrl.'/'.$role->id;
    $base = 'https://shop.laravel.backend';
    $confirm = $this->get($url.'/delete')->assertOk()->assertSee('确认删除')->viewData('deleteUrl');
    $this->delete($url)->assertForbidden();
    $this->actingAs(backendRoleDeveloper($this->developerRole))->delete($base.$confirm)->assertForbidden();
    $this->actingAs($developer);
    config(['heji.profile' => SiteProfile::Shop->value]);
    $this->delete($base.$confirm)->assertForbidden();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->travel(11)->minutes();
    $this->delete($base.$confirm)->assertForbidden();
    $this->travelBack();

    $forged = URL::temporarySignedRoute('shop.backend.roles.destroy', now()->addMinute(), [
        'role' => $this->adminRole->id, 'confirmed_by' => $developer->id, 'confirmed_profile' => 'shop.dev',
    ], absolute: false);
    $this->delete($base.$forged)->assertForbidden();
    $this->delete($base.$confirm)->assertStatus(303)->assertRedirect($this->rolesUrl);
    $this->assertModelMissing($role);
    expect($member->fresh()->backend_role_id)->toBeNull();
    $this->delete($base.$confirm)->assertNotFound();
});

it('grants and revokes developer through the interactive command for the selected site', function () {
    $this->artisan('heji:developer:grant', ['user' => $this->administrator->id, '--no-interaction' => true])->assertFailed();
    $this->artisan('heji:developer:grant', ['user' => 'invalid'])->assertFailed();
    $this->artisan('heji:developer:grant', ['user' => $this->administrator->id])->assertFailed();

    $this->mock(CreateSiteAdministrator::class)->shouldReceive('assertTarget')->andReturn(SiteProfile::ShopDev);
    $prompt = 'Grant developer access to account #'.$this->administrator->id.' in shop.dev?';
    $this->artisan('heji:developer:grant', ['user' => $this->administrator->id])->expectsConfirmation($prompt, 'no')->assertFailed();
    expect($this->administrator->fresh()->backend_role_id)->toBeNull();

    $other = User::factory()->unverified()->create(['is_site_admin' => true]);
    $this->artisan('heji:developer:grant', ['user' => $other->id])
        ->expectsConfirmation('Grant developer access to account #'.$other->id.' in shop.dev?', 'yes')->assertFailed();
    $this->artisan('heji:developer:grant', ['user' => $this->administrator->id])
        ->expectsConfirmation($prompt, 'yes')->expectsOutput('Developer access granted.')->assertSuccessful();
    expect($this->administrator->fresh()->backend_role_id)->toBe($this->developerRole->id);
    $this->actingAs($this->administrator)->get($this->rolesUrl)->assertOk();
    $this->artisan('heji:developer:grant', ['user' => $this->administrator->id, '--revoke' => true])
        ->expectsConfirmation('Revoke developer access from account #'.$this->administrator->id.' in shop.dev?', 'yes')
        ->expectsOutput('Developer access revoked.')->assertSuccessful();
    $this->get($this->rolesUrl)->assertForbidden();
    $this->get('https://shop.laravel.backend/')->assertOk();
});

it('reapplies the role migration and preserves existing users and administrator access', function () {
    $migration = require database_path('common/migrations/2026_12_27_000002_create_backend_roles_table.php');
    $migration->down();
    expect(Schema::hasTable('backend_roles'))->toBeFalse()->and(Schema::hasColumn('users', 'backend_role_id'))->toBeFalse();
    $migration->up();
    expect(BackendRole::query()->count())->toBe(10)->and($this->administrator->fresh()->backend_role_id)->toBeNull();
    $this->actingAs($this->administrator)->get('https://shop.laravel.backend/categories')->assertOk();
});
