<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendPages;
use App\common\Services\RoleAdministrators;
use App\common\Services\RolePermissions;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $this->manager = User::factory()->create(['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]);
    $this->role = BackendRole::query()->where('name', '财务')->sole();
    $this->otherRole = BackendRole::query()->where('name', '仓库')->sole();
    $this->role->update(['pages' => ['home', 'categories.index']]);
    $this->otherRole->update(['pages' => ['home']]);
    $this->first = User::factory()->create(['username' => 'finance_first', 'backend_role_id' => $this->role->id]);
    $this->second = User::factory()->create(['username' => 'finance_second', 'backend_role_id' => $this->role->id]);
    $this->foreign = User::factory()->create(['username' => 'warehouse_member', 'backend_role_id' => $this->otherRole->id]);
    $this->base = 'https://shop.laravel.backend';
    $this->url = $this->base.'/roles/'.$this->role->id.'/administrator';
    $this->administrators = app(RoleAdministrators::class);
});

it('appoints multiple administrators independently and revokes only the selected account', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/roles/'.$this->role->id.'/administrator';
    $pages = $this->role->pages;
    expect($this->administrators->eligible($this->role))->toBeTrue()
        ->and($this->administrators->members($this->role)->total())->toBe(0);

    $this->actingAs($this->developer)->get($url)->assertOk()->assertSee('暂无角色管理员')
        ->assertSee('共 0 个账号')->assertSee('name="_token"', false);
    $this->patch($url, ['operation' => 'assign', 'username' => strtoupper($this->first->username)])
        ->assertStatus(303)->assertRedirect($url);
    $this->actingAs($this->manager)->patch($url, ['operation' => 'assign', 'username' => $this->second->username])
        ->assertStatus(303)->assertRedirect($url);

    expect($this->first->fresh()->is_role_admin)->toBeTrue()
        ->and($this->second->fresh()->is_role_admin)->toBeTrue()
        ->and($this->administrators->members($this->role)->total())->toBe(2);

    $this->patch($url, ['operation' => 'assign', 'username' => $this->second->username])->assertStatus(303);
    $response = $this->get($url)->assertOk()->assertSee('共 2 个账号')
        ->assertSeeInOrder([$this->first->username, $this->second->username])
        ->assertDontSee($this->first->email)->assertDontSee($this->second->email);
    $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
    expect($html->querySelectorAll('main form input[name="account_id"]')->length)->toBe(2)
        ->and($html->querySelectorAll('main form input[name="_token"]')->length)->toBe(3);

    $this->patch($url, ['operation' => 'revoke', 'account_id' => $this->first->id])
        ->assertStatus(303)->assertSessionHas('role_status', '已取消角色管理员。');
    $this->patch($url, ['operation' => 'revoke', 'account_id' => $this->first->id])->assertStatus(303);

    expect($this->first->fresh()->is_role_admin)->toBeFalse()
        ->and($this->second->fresh()->is_role_admin)->toBeTrue()
        ->and($this->first->fresh()->backend_role_id)->toBe($this->role->id)
        ->and($this->second->fresh()->backend_role_id)->toBe($this->role->id)
        ->and($this->role->fresh()->pages)->toBe($pages)
        ->and($this->administrators->members($this->role)->total())->toBe(1);

    $this->get($url)->assertOk()->assertSee('共 1 个账号')
        ->assertSee($this->second->username)->assertDontSee($this->first->username);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('shows only the own role and view button to every administrator and no entry to ordinary members', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $path = '/roles/'.$this->role->id;
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->second->forceFill(['is_role_admin' => true])->save();
    $ordinary = User::factory()->create(['backend_role_id' => $this->role->id]);

    foreach ([$this->first, $this->second] as $actor) {
        expect($this->administrators->managedRoleId($actor))->toBe($this->role->id)
            ->and($this->administrators->manages($actor, $this->role->id))->toBeTrue()
            ->and($this->administrators->manages($actor, $this->otherRole->id))->toBeFalse()
            ->and(Gate::forUser($actor)->allows($module.'.roles.manage'))->toBeTrue()
            ->and(Gate::forUser($actor)->allows($module.'.roles.view', [$this->role->id]))->toBeTrue()
            ->and(Gate::forUser($actor)->allows($module.'.roles.view', [$this->otherRole->id]))->toBeFalse()
            ->and(Gate::forUser($actor)->allows($module.'.roles.own', [$this->role->id]))->toBeTrue()
            ->and(Gate::forUser($actor)->allows($module.'.roles.create'))->toBeFalse()
            ->and(Gate::forUser($actor)->allows($module.'.roles.administrator'))->toBeFalse()
            ->and(Gate::forUser($actor)->allows($module.'.roles.delete'))->toBeFalse();

        $this->actingAs($actor)->get($base.'/')->assertOk()
            ->assertSee('href="/roles"', false)->assertDontSee('data-sidebar-group="developer"', false);

        $response = $this->get($base.'/roles')->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSee('财务')->assertSee('查看权限')
            ->assertDontSee('仓库')->assertDontSee('新增角色')
            ->assertDontSee('角色管理员')->assertDontSee('aria-label="删除 ', false);

        expect($response->viewData('roles')->getCollection()->pluck('id')->all())->toBe([$this->role->id]);
        $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
        expect($html->querySelectorAll('main ul[role="list"] > li')->length)->toBe(1)
            ->and($html->querySelectorAll('main ul[role="list"] > li a')->length)->toBe(1)
            ->and($html->querySelector('main ul[role="list"] > li a')->getAttribute('href'))->toBe($path)
            ->and($html->querySelector('main form'))->toBeNull();

        $detail = $this->get($base.$path)->assertOk()
            ->assertViewIs('common::backend.roles.edit')
            ->assertSee('财务的权限')->assertSee('value="categories.index"', false)
            ->assertSee('保存权限')->assertSee('分配此角色')
            ->assertSee('已分配账号')->assertSee('共 3 个账号');

        // The sidebar displays the signed-in account. The member list may
        // expose own-role login names only, never other members' emails.
        $detailHtml = HTMLDocument::createFromString($detail->getContent() ?: '', overrideEncoding: 'UTF-8');
        $main = $detailHtml->querySelector('main#backend-content');
        $account = $detailHtml->querySelector('#backend-account .backend-account-details');

        expect($main)->not->toBeNull()
            ->and($account)->not->toBeNull()
            ->and($account->textContent)->toContain($actor->email)
            ->and($main->querySelectorAll('form')->length)->toBe(3)
            ->and($main->querySelector('form')->getAttribute('action'))->toBe($path)
            ->and($main->querySelector('input[name="_method"]')->getAttribute('value'))->toBe('PATCH')
            ->and($main->querySelector('input[name="permission_revision"]'))->not->toBeNull()
            ->and($main->querySelector('input[name="username"]'))->not->toBeNull()
            ->and($main->querySelectorAll('form[data-confirm-role-removal]')->length)->toBe(1)
            ->and($main->querySelector('form[data-confirm-role-removal]')->getAttribute('data-confirm-role-removal'))->toBe($ordinary->username)
            ->and($main->querySelector('input[value="categories.delete"]'))->toBeNull();

        $mainHtml = $detailHtml->saveHtml($main);
        foreach ([$this->first, $this->second, $this->foreign, $ordinary, $this->developer, $this->manager] as $member) {
            expect($mainHtml)->not->toContain(e($member->email));

            // Even outside the main content, another account's email must
            // never be exposed to a scoped administrator.
            if (! $member->is($actor)) {
                $detail->assertDontSee($member->email);
            }
        }

        foreach ([$this->first, $this->second, $ordinary] as $member) {
            expect($mainHtml)->toContain(e($member->username));
        }
        expect($mainHtml)->not->toContain(e($this->foreign->username));

        $this->get($base.'/roles/'.$this->otherRole->id)->assertForbidden();
    }

    $this->actingAs($ordinary)->get($base.'/')->assertOk()->assertDontSee('href="/roles"', false);
    $this->get($base.'/roles')->assertForbidden();
    $this->get($base.$path)->assertForbidden();
    $this->postJson($base.'/roles', ['name' => 'ordinary-forged'])->assertForbidden();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('blocks all forbidden writes and cross-role access for scoped administrators', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->actingAs($this->first);
    $before = BackendRole::query()->count();
    $pages = $this->role->pages;

    $this->postJson($base.'/roles', ['name' => 'forged-role'])->assertForbidden();

    foreach ([$this->role, $this->otherRole] as $role) {
        $url = $base.'/roles/'.$role->id;
        $this->get($url.'/administrator')->assertForbidden();
        $this->patchJson($url.'/administrator', ['operation' => 'assign', 'username' => $this->second->username])->assertForbidden();
        $this->patchJson($url.'/administrator', ['operation' => 'revoke', 'account_id' => $this->first->id])->assertForbidden();
        $this->patchJson($url, [
            'pages' => ['home', 'categories.index', 'categories.delete'],
            'permission_revision' => app(RolePermissions::class)->revision($role),
        ])->assertForbidden();
        $this->postJson($url.'/membership', ['operation' => 'assign', 'username' => $this->foreign->username])->assertForbidden();
        $this->get($url.'/delete')->assertForbidden();
        $signed = URL::temporarySignedRoute($module.'.backend.roles.destroy', now()->addMinutes(5), [
            'role' => $role->id, 'confirmed_by' => $this->first->id, 'confirmed_profile' => $profile->value,
        ], absolute: false);
        $this->delete($base.$signed)->assertForbidden();
    }

    foreach (array_diff(['shop', 'stock', 'recipe'], [$module]) as $other) {
        expect(Gate::forUser($this->first)->allows($other.'.roles.manage'))->toBeFalse()
            ->and(Gate::forUser($this->first)->allows($other.'.roles.view', [$this->role->id]))->toBeFalse();
        $this->get('https://'.$other.'.laravel.backend/roles')->assertNotFound();
    }

    expect(BackendRole::query()->count())->toBe($before)
        ->and($this->role->fresh()->pages)->toBe($pages)
        ->and($this->first->fresh()->is_role_admin)->toBeTrue()
        ->and($this->second->fresh()->is_role_admin)->toBeFalse()
        ->and($this->foreign->fresh()->backend_role_id)->toBe($this->otherRole->id);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('lets the developer and manager see permitted buttons and delete business roles without deleting accounts', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $fixed = [
        BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole(),
        BackendRole::query()->where('name', '经理')->sole(),
    ];
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->second->forceFill(['is_role_admin' => true])->save();

    foreach ([$this->developer, $this->manager] as $actor) {
        $response = $this->actingAs($actor)->get($base.'/roles')->assertOk()
            ->assertSee('新增角色')->assertSee('角色管理员')->assertSee('查看权限')
            ->assertSee('href="/roles/'.$this->role->id.'/delete"', false);
        foreach ($fixed as $role) {
            expect($this->administrators->eligible($role))->toBeFalse();
            $response->assertDontSee('href="/roles/'.$role->id.'/administrator"', false)
                ->assertDontSee('href="/roles/'.$role->id.'/delete"', false);
            $this->get($base.'/roles/'.$role->id.'/administrator')->assertForbidden();
            $this->patchJson($base.'/roles/'.$role->id.'/administrator', [
                'operation' => 'assign', 'username' => $this->first->username,
            ])->assertForbidden();
            $this->get($base.'/roles/'.$role->id.'/delete')->assertForbidden();
            $signed = URL::temporarySignedRoute($module.'.backend.roles.destroy', now()->addMinutes(5), [
                'role' => $role->id, 'confirmed_by' => $actor->id, 'confirmed_profile' => $profile->value,
            ], absolute: false);
            $this->delete($base.$signed)->assertForbidden();
        }
    }

    // The manager is permitted to delete an ordinary business role.
    $url = $base.'/roles/'.$this->role->id;
    $this->get($url)->assertOk()->assertSee('保存权限')->assertSee('分配此角色');
    $confirmation = $this->get($url.'/delete')->assertOk();
    $this->delete($base.$confirmation->viewData('deleteUrl'))->assertStatus(303);
    $this->assertModelMissing($this->role);
    foreach ([$this->first, $this->second] as $member) {
        $this->assertModelExists($member);
        expect($member->fresh()->backend_role_id)->toBeNull()
            ->and($member->fresh()->is_role_admin)->toBeFalse();
    }
    $this->assertModelExists($this->otherRole);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects invalid candidates malformed requests and cross-role revocations', function () {
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->foreign->forceFill(['is_role_admin' => true])->save();
    $unverified = User::factory()->unverified()->create(['backend_role_id' => $this->role->id]);
    $unassigned = User::factory()->create();

    $this->actingAs($this->manager);
    foreach ([$this->foreign, $unverified, $unassigned, $this->developer, $this->manager] as $candidate) {
        $this->patchJson($this->url, ['operation' => 'assign', 'username' => $candidate->username])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    $this->patchJson($this->url, ['operation' => 'assign', 'username' => 'missing_account'])
        ->assertUnprocessable()->assertJsonValidationErrors('username');
    $this->patchJson($this->url, ['operation' => 'revoke', 'account_id' => $this->foreign->id])
        ->assertUnprocessable()->assertJsonValidationErrors('account_id');
    foreach ([null, 0, 1, 2, 'invalid', [3]] as $id) {
        $this->patchJson($this->url, ['operation' => 'revoke', 'account_id' => $id])
            ->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }
    $this->patchJson($this->url, ['operation' => 'assign', 'username' => $this->second->username, 'account_id' => $this->first->id])
        ->assertUnprocessable()->assertJsonValidationErrors('account_id');
    $this->patchJson($this->url, ['operation' => 'grant-all'])->assertUnprocessable()->assertJsonValidationErrors('operation');
    $this->patchJson($this->url, ['operation' => 'assign', 'username' => ['invalid']])->assertUnprocessable()->assertJsonValidationErrors('username');

    expect($this->first->fresh()->is_role_admin)->toBeTrue()
        ->and($this->foreign->fresh()->is_role_admin)->toBeTrue()
        ->and($this->second->fresh()->is_role_admin)->toBeFalse();
});

it('keeps the database membership constraints but allows unlimited administrators and pagination', function () {
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->second->forceFill(['is_role_admin' => true])->save();
    for ($i = 1; $i <= 25; $i++) {
        User::factory()->create([
            'username' => sprintf('finance_extra_%02d', $i),
            'backend_role_id' => $this->role->id, 'is_role_admin' => true,
        ]);
    }
    $unverified = User::factory()->unverified()->create(['backend_role_id' => $this->role->id]);
    $unassigned = User::factory()->create();
    $fixedRole = BackendRole::query()->where('name', '经理')->sole();
    $fixedMember = User::factory()->create(['backend_role_id' => $fixedRole->id]);

    foreach ([$unverified, $unassigned, $this->manager, $this->developer, $fixedMember] as $candidate) {
        expect(fn () => DB::transaction(fn () => User::query()->whereKey($candidate->id)
            ->update(['is_role_admin' => true])))->toThrow(QueryException::class);
    }

    expect($this->first->isFillable('is_role_admin'))->toBeFalse()
        ->and($this->first->toArray())->not->toHaveKey('is_role_admin');

    $firstPage = $this->actingAs($this->developer)->get($this->url)->assertOk()
        ->assertSee('共 27 个账号')->viewData('administrators');
    $secondPage = $this->get($this->url.'?administrators_page=2')->assertOk()
        ->assertSee('共 27 个账号')->viewData('administrators');
    expect($firstPage->count())->toBe(25)->and($secondPage->count())->toBe(2)
        ->and($secondPage->firstItem())->toBe(26);
});

it('revokes management access immediately on membership or verification changes without affecting other administrators', function () {
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->second->forceFill(['is_role_admin' => true])->save();
    $this->actingAs($this->first)->get($this->base.'/roles')->assertOk();

    User::query()->whereKey($this->first->id)->update(['email_verified_at' => null]);
    expect($this->first->fresh()->is_role_admin)->toBeFalse()
        ->and($this->administrators->managedRoleId($this->first))->toBeNull();
    $this->first->fresh()->markEmailAsVerified();
    $this->get($this->base.'/roles')->assertForbidden();

    $this->actingAs($this->developer)->post($this->base.'/roles/'.$this->otherRole->id.'/membership', [
        'operation' => 'assign', 'username' => $this->second->username,
    ])->assertStatus(303);
    expect($this->second->fresh()->is_role_admin)->toBeFalse()
        ->and($this->second->fresh()->backend_role_id)->toBe($this->otherRole->id)
        ->and($this->administrators->managedRoleId($this->second))->toBeNull();

    $this->second->fresh()->forceFill(['is_role_admin' => true])->save();
    $this->post($this->base.'/roles/'.$this->otherRole->id.'/membership', [
        'operation' => 'remove', 'username' => $this->second->username, 'account_id' => $this->second->id,
    ])->assertStatus(303);
    expect($this->second->fresh()->is_role_admin)->toBeFalse()
        ->and($this->second->fresh()->backend_role_id)->toBeNull();
});

it('does not trust forged identities and permits the management landing page without granting other business permissions', function () {
    $this->role->update(['pages' => []]);
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->second->forceFill(['id' => $this->first->id, 'is_role_admin' => true]);
    $unsaved = new User;
    $unsaved->forceFill(['id' => $this->first->id, 'is_role_admin' => true]);

    expect($this->administrators->managedRoleId($this->second))->toBeNull()
        ->and($this->administrators->managedRoleId($unsaved))->toBeNull()
        ->and($this->administrators->managedRoleId($this->manager))->toBeNull()
        ->and($this->administrators->managedRoleId($this->developer))->toBeNull();

    $this->actingAs($this->first)->get($this->base.'/')->assertOk()->assertSee('href="/roles"', false);
    $this->get($this->base.'/roles')->assertOk();
    expect(Gate::forUser($this->first)->allows('shop.backend.categories.index'))->toBeFalse();
    $this->first->delete();
    expect($this->administrators->managedRoleId($this->first))->toBeNull();
});

it('rechecks service authorization and rejects anonymous or revoked managers', function () {
    expect($this->administrators->eligible(new BackendRole))->toBeFalse();
    expect(fn () => $this->administrators->change($this->first, 'shop', $this->role->id, 'assign', $this->first->username, null))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $this->administrators->change($this->manager, 'stock', $this->role->id, 'assign', $this->first->username, null))
        ->toThrow(AuthorizationException::class);

    $this->get($this->url)->assertRedirect($this->base.'/login');
    $this->patchJson($this->url, ['operation' => 'assign', 'username' => $this->first->username])->assertUnauthorized();
    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => null]);
    $this->actingAs($this->manager)->patchJson($this->url, ['operation' => 'assign', 'username' => $this->first->username])->assertForbidden();
    expect($this->first->fresh()->is_role_admin)->toBeFalse();
});

it('audits administrator grants and revocations without recording passwords', function () {
    $this->actingAs($this->developer)->patch($this->url, ['operation' => 'assign', 'username' => $this->first->username])->assertStatus(303);
    User::query()->whereKey($this->first->id)->update(['backend_role_id' => $this->otherRole->id]);
    $audit = DB::table('heji_database_audit')->where('source_table', 'users')
        ->where('record_key', (string) $this->first->id)->where('operation', 'UPDATE');

    expect((clone $audit)->whereRaw("after_data->>'is_role_admin' = ?", ['true'])->exists())->toBeTrue()
        ->and((clone $audit)->whereRaw("before_data->>'is_role_admin' = ?", ['true'])
            ->whereRaw("after_data->>'is_role_admin' = ?", ['false'])->exists())->toBeTrue()
        ->and((clone $audit)->whereRaw("jsonb_exists(after_data, 'password')")->exists())->toBeFalse();
});

it('never makes role-management gates assignable business permissions', function () {
    foreach (['manage', 'create', 'administrator', 'own', 'view', 'delete', 'membership'] as $ability) {
        Route::get('/role-catalog-'.$ability, fn (): string => 'ok')
            ->middleware(['can:shop.backend.private-'.$ability.'.index', 'can:shop.roles.'.$ability.',role'])
            ->name('shop.backend.private-'.$ability.'.index');
    }
    $labels = BackendPages::labels();
    foreach (['manage', 'create', 'administrator', 'own', 'view', 'delete', 'membership'] as $ability) {
        expect($labels)->not->toHaveKey('roles.'.$ability)->not->toHaveKey('private-'.$ability.'.index');
    }
});

it('refuses a lossy migration rollback and can reapply both migrations without restoring grants', function () {
    $this->first->forceFill(['is_role_admin' => true])->save();
    $this->second->forceFill(['is_role_admin' => true])->save();
    $multiple = require database_path('common/migrations/2026_12_28_235903_allow_multiple_role_administrators.php');
    $original = require database_path('common/migrations/2026_12_28_235902_add_role_administrator_to_users.php');

    expect(fn () => $multiple->down())->toThrow(RuntimeException::class);
    expect($this->administrators->members($this->role)->total())->toBe(2);
    $this->second->forceFill(['is_role_admin' => false])->save();
    $multiple->down();
    $original->down();
    expect(Schema::hasColumn('users', 'is_role_admin'))->toBeFalse();
    $original->up();
    $multiple->up();
    expect($this->first->fresh()->is_role_admin)->toBeFalse()
        ->and($this->first->fresh()->backend_role_id)->toBe($this->role->id)
        ->and($this->administrators->members($this->role)->total())->toBe(0);
});

it('binds role deletion confirmation to the current authorized actor and protects reserved membership', function () {
    $url = $this->base.'/roles/'.$this->role->id;
    $this->actingAs($this->manager)->delete($url)->assertForbidden();
    $confirmation = $this->get($url.'/delete')->assertOk();
    $signed = $this->base.$confirmation->viewData('deleteUrl');

    $this->actingAs($this->developer)->delete($signed)->assertForbidden();
    $this->postJson($url.'/membership', ['operation' => 'assign', 'username' => $this->manager->username])
        ->assertUnprocessable()->assertJsonValidationErrors('username');

    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => null]);
    $this->actingAs($this->manager)->delete($signed)->assertForbidden();
    $this->assertModelExists($this->role);

    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => now()]);
    $this->actingAs($this->manager->fresh())->delete($signed)->assertStatus(303);
    $this->assertModelMissing($this->role);
});
