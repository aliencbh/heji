<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendAccess;
use App\common\Services\RoleAdministrators;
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
    config(['heji.profile' => SiteProfile::ShopDev->value]);

    $this->developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $this->manager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now(),
    ]);

    $this->role = BackendRole::query()->where('name', '财务')->sole();
    $this->otherRole = BackendRole::query()->where('name', '仓库')->sole();
    $this->role->update(['pages' => ['home', 'categories.index', 'categories.edit']]);
    $this->otherRole->update(['pages' => ['home', 'categories.index']]);

    $this->firstAdmin = User::factory()->create([
        'username' => 'finance_delete_admin_one',
        'backend_role_id' => $this->role->id,
        'is_role_admin' => true,
    ]);
    $this->secondAdmin = User::factory()->create([
        'username' => 'finance_delete_admin_two',
        'backend_role_id' => $this->role->id,
        'is_role_admin' => true,
    ]);
    $this->member = User::factory()->create([
        'username' => 'finance_delete_member',
        'backend_role_id' => $this->role->id,
    ]);
    $this->foreign = User::factory()->create([
        'username' => 'warehouse_delete_admin',
        'backend_role_id' => $this->otherRole->id,
        'is_role_admin' => true,
    ]);
    $this->unassigned = User::factory()->create();
});

it('deletes only the selected business role and immediately revokes its grants without deleting accounts', function (SiteProfile $profile, string $module, string $actorType) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $path = '/roles/'.$this->role->id;
    $actor = $actorType === 'developer' ? $this->developer : $this->manager;
    $members = [$this->firstAdmin, $this->secondAdmin, $this->member];
    $usersBefore = DB::table('users')->orderBy('id')->pluck('email', 'id')->all();
    $rolesBefore = BackendRole::query()->where('id', '<>', $this->role->id)
        ->orderBy('id')->pluck('name', 'id')->all();
    $foreignBefore = DB::table('users')->where('id', $this->foreign->id)
        ->first(['id', 'backend_role_id', 'is_role_admin', 'email_verified_at']);

    foreach ($members as $member) {
        expect(Gate::forUser($member)->allows($module.'.backend.categories.edit'))->toBeTrue();
    }
    expect(Gate::forUser($this->firstAdmin)->allows($module.'.roles.manage'))->toBeTrue()
        ->and(Gate::forUser($this->secondAdmin)->allows($module.'.roles.manage'))->toBeTrue();

    $this->actingAs($actor)->get($base.'/roles')->assertOk()
        ->assertSee('href="'.$path.'/delete"', false);
    $confirmation = $this->get($base.$path.'/delete')->assertOk()
        ->assertViewIs('common::backend.roles.delete')
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('确定删除角色')
        ->assertSee('财务')
        ->assertSee('确认删除')
        ->assertSee('删除角色不会删除用户账号');

    expect($confirmation->viewData('memberCount'))->toBe(3)
        ->and($confirmation->viewData('administratorCount'))->toBe(2);

    $signed = $confirmation->viewData('deleteUrl');
    $html = HTMLDocument::createFromString($confirmation->getContent() ?: '', overrideEncoding: 'UTF-8');
    $form = $html->querySelector('main#backend-content form');
    expect($form)->not->toBeNull()
        ->and($form->getAttribute('method'))->toBe('POST')
        ->and($form->getAttribute('action'))->toBe($signed)
        ->and($form->querySelector('input[name="_method"]')->getAttribute('value'))->toBe('DELETE')
        ->and($form->querySelector('input[name="_token"]'))->not->toBeNull()
        ->and($form->querySelector('a[href="/roles"]'))->not->toBeNull()
        ->and(trim($form->querySelector('[data-role-delete-member-count]')->textContent))->toBe('3')
        ->and(trim($form->querySelector('[data-role-delete-administrator-count]')->textContent))->toBe('2');

    $parts = parse_url($signed);
    parse_str($parts['query'], $query);
    expect($parts['path'])->toBe($path)
        ->and($query['confirmed_by'])->toBe((string) $actor->id)
        ->and($query['confirmed_profile'])->toBe($profile->value)
        ->and((int) $query['expires'])->toBeGreaterThan(now()->timestamp)
        ->and((int) $query['expires'])->toBeLessThanOrEqual(now()->addMinutes(10)->timestamp)
        ->and($query['signature'])->toMatch('/\A[0-9a-f]{64}\z/')
        ->and($query['deletion_revision'])->toMatch('/\A[0-9a-f]{64}\z/');

    // Confirmation, cancellation and a GET to the signed resource are read-only.
    $this->get($base.'/roles')->assertOk();
    $this->get($base.$signed)->assertOk();
    $this->assertModelExists($this->role);
    foreach ($members as $member) {
        expect($member->fresh()->backend_role_id)->toBe($this->role->id);
    }

    // Submit the actual HTML form method override, not only a direct DELETE.
    $this->post($base.$signed, ['_method' => 'DELETE', '_token' => $form->querySelector('input[name="_token"]')->getAttribute('value')])
        ->assertStatus(303)->assertRedirect($base.'/roles')
        ->assertSessionHas('role_status', '已删除角色。');

    $this->assertModelMissing($this->role);
    expect(DB::table('users')->orderBy('id')->pluck('email', 'id')->all())->toBe($usersBefore)
        ->and(BackendRole::query()->orderBy('id')->pluck('name', 'id')->all())->toBe($rolesBefore)
        ->and((array) DB::table('users')->where('id', $this->foreign->id)
            ->first(['id', 'backend_role_id', 'is_role_admin', 'email_verified_at']))->toBe((array) $foreignBefore)
        ->and(Gate::forUser($this->foreign)->allows($module.'.roles.manage'))->toBeTrue()
        ->and(Gate::forUser($this->foreign)->allows($module.'.backend.categories.index'))->toBeTrue();

    foreach ($members as $member) {
        $this->assertModelExists($member);
        expect($member->fresh()->backend_role_id)->toBeNull()
            ->and($member->fresh()->is_role_admin)->toBeFalse()
            ->and(app(RoleAdministrators::class)->managedRoleId($member))->toBeNull()
            ->and(app(BackendAccess::class)->allows($member, 'categories.edit'))->toBeFalse()
            ->and(Gate::forUser($member)->allows($module.'.roles.manage'))->toBeFalse();

        $audit = DB::table('heji_database_audit')->where('source_table', 'users')
            ->where('record_key', (string) $member->id)->where('operation', 'UPDATE')
            ->whereRaw("before_data->>'backend_role_id' = ?", [$this->role->id])
            ->whereRaw("after_data->>'backend_role_id' IS NULL");

        expect((clone $audit)->exists())->toBeTrue()
            ->and((clone $audit)->whereRaw("jsonb_exists(after_data, 'password')")->exists())->toBeFalse();

        if ($member->is($this->firstAdmin) || $member->is($this->secondAdmin)) {
            expect((clone $audit)->whereRaw("before_data->>'is_role_admin' = ?", ['true'])
                ->whereRaw("after_data->>'is_role_admin' = ?", ['false'])->exists())->toBeTrue();
        }
    }

    // A repeated valid confirmation cannot delete a second role or account.
    $this->delete($base.$signed)->assertNotFound();
    $this->get($base.$path.'/delete')->assertNotFound();
    $this->get($base.'/roles')->assertOk()->assertDontSee('href="'.$path.'/delete"', false);
    expect(DB::table('users')->orderBy('id')->pluck('email', 'id')->all())->toBe($usersBefore)
        ->and(BackendRole::query()->orderBy('id')->pluck('name', 'id')->all())->toBe($rolesBefore);

    // Recreating the same role name must not revive an old signed URL.
    $replacement = BackendRole::query()->create(['name' => '财务', 'pages' => []]);
    expect($replacement->id)->not->toBe($this->role->id);
    $this->delete($base.$signed)->assertNotFound();
    $this->assertModelExists($replacement);

    // Even stale authenticated administrator models cannot retain access.
    $this->actingAs($this->firstAdmin)->get($base.'/roles')->assertForbidden();
    $this->get($base.$path)->assertForbidden();
    $this->postJson($base.$path.'/membership', [
        'operation' => 'assign', 'username' => $this->unassigned->username,
    ])->assertForbidden();
})->with([
    'shop developer' => [SiteProfile::ShopDev, 'shop', 'developer'],
    'shop manager' => [SiteProfile::ShopDev, 'shop', 'manager'],
    'stock developer' => [SiteProfile::StockDev, 'stock', 'developer'],
    'stock manager' => [SiteProfile::StockDev, 'stock', 'manager'],
    'recipe developer' => [SiteProfile::RecipeDev, 'recipe', 'developer'],
    'recipe manager' => [SiteProfile::RecipeDev, 'recipe', 'manager'],
]);

it('denies role deletion to guests scoped administrators ordinary members and revoked managers even with a valid signature', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $path = '/roles/'.$this->role->id;
    $usersBefore = DB::table('users')->orderBy('id')->get(['id', 'backend_role_id', 'is_role_admin'])->map(fn ($row) => (array) $row)->all();
    $rolesBefore = BackendRole::query()->orderBy('id')->pluck('name', 'id')->all();
    $legacy = User::factory()->create(['is_site_admin' => true]);

    $this->get($base.$path.'/delete')->assertRedirect($base.'/login');
    $this->deleteJson($base.$path)->assertUnauthorized();

    foreach ([$this->firstAdmin, $this->secondAdmin, $this->foreign, $this->member, $this->unassigned, $legacy] as $actor) {
        // Test-only signing intentionally bypasses the confirmation page:
        // a cryptographically valid URL is never a substitute for the Gate.
        $signed = URL::temporarySignedRoute($module.'.backend.roles.destroy', now()->addMinutes(5), [
            'role' => $this->role->id,
            'confirmed_by' => $actor->id,
            'confirmed_profile' => $profile->value,
        ], absolute: false);

        expect(Gate::forUser($actor)->allows($module.'.roles.delete'))->toBeFalse();
        $this->actingAs($actor)->get($base.$path.'/delete')->assertForbidden();
        $this->deleteJson($base.$signed)->assertForbidden();
    }

    $confirmation = $this->actingAs($this->manager)->get($base.$path.'/delete')->assertOk();
    $signed = $confirmation->viewData('deleteUrl');

    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => null]);
    $this->deleteJson($base.$signed)->assertForbidden();
    $this->get($base.$path.'/delete')->assertForbidden();

    User::query()->whereKey(User::MANAGER_ID)->update([
        'manager_confirmed_at' => now(),
        'email_verified_at' => null,
    ]);
    $this->actingAs($this->manager->fresh())->deleteJson($base.$signed)->assertForbidden();

    $developerSigned = $this->actingAs($this->developer)->get($base.$path.'/delete')
        ->assertOk()->viewData('deleteUrl');
    User::query()->whereKey(User::DEVELOPER_ID)->update(['email_verified_at' => null]);
    $this->deleteJson($base.$developerSigned)->assertForbidden();
    $this->actingAs($this->developer->fresh())->deleteJson($base.$developerSigned)->assertForbidden();

    $this->assertModelExists($this->role);
    expect(BackendRole::query()->orderBy('id')->pluck('name', 'id')->all())->toBe($rolesBefore)
        ->and(DB::table('users')->where('id', '<>', $legacy->id)->orderBy('id')
            ->get(['id', 'backend_role_id', 'is_role_admin'])->map(fn ($row) => (array) $row)->all())->toBe($usersBefore);
    $this->assertModelExists($legacy);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects unsigned altered expired actor mismatched and cross site deletion confirmations', function (SiteProfile $profile, string $module, SiteProfile $otherProfile, string $otherModule) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $path = '/roles/'.$this->role->id;
    $confirmation = $this->actingAs($this->manager)->get($base.$path.'/delete')->assertOk();
    $signed = $confirmation->viewData('deleteUrl');

    $this->deleteJson($base.$path)->assertForbidden();

    $tampered = preg_replace('/signature=[0-9a-f]{64}/', 'signature='.str_repeat('0', 64), $signed);
    expect($tampered)->not->toBe($signed);
    $this->deleteJson($base.$tampered)->assertForbidden();

    $otherPath = str_replace('/roles/'.$this->role->id, '/roles/'.$this->otherRole->id, $signed);
    expect($otherPath)->not->toBe($signed);
    $this->deleteJson($base.$otherPath)->assertForbidden();

    $this->deleteJson($base.$signed.'&extra=1')->assertForbidden();

    $tamperedRevision = preg_replace('/deletion_revision=[0-9a-f]{64}/',
        'deletion_revision='.str_repeat('0', 64), $signed);
    expect($tamperedRevision)->not->toBe($signed);
    $this->deleteJson($base.$tamperedRevision)->assertForbidden();
    $this->actingAs($this->developer)->deleteJson($base.$signed)->assertForbidden();

    $this->actingAs($this->manager);
    $wrongProfile = URL::temporarySignedRoute($module.'.backend.roles.destroy', now()->addMinutes(5), [
        'role' => $this->role->id,
        'confirmed_by' => $this->manager->id,
        'confirmed_profile' => $otherProfile->value,
    ], absolute: false);
    $this->deleteJson($base.$wrongProfile)->assertForbidden();

    // Relative signatures do not bind a host. The selected site/profile must.
    $this->deleteJson('https://'.$otherModule.'.laravel.backend'.$signed)->assertNotFound();
    config(['heji.profile' => $otherProfile->value]);
    try {
        $this->deleteJson('https://'.$otherModule.'.laravel.backend'.$signed)->assertForbidden();
    } finally {
        config(['heji.profile' => $profile->value]);
    }

    $this->travel(11)->minutes();
    try {
        $this->deleteJson($base.$signed)->assertForbidden();
    } finally {
        $this->travelBack();
    }

    $this->assertModelExists($this->role);
    $this->assertModelExists($this->otherRole);
    expect($this->firstAdmin->fresh()->backend_role_id)->toBe($this->role->id)
        ->and($this->firstAdmin->fresh()->is_role_admin)->toBeTrue()
        ->and($this->secondAdmin->fresh()->is_role_admin)->toBeTrue()
        ->and($this->foreign->fresh()->backend_role_id)->toBe($this->otherRole->id);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', SiteProfile::StockDev, 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', SiteProfile::RecipeDev, 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', SiteProfile::ShopDev, 'shop'],
]);

it('protects reserved and retired roles and rejects missing role IDs on every backend', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $developerRole = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
    $managerRole = BackendRole::query()->where('name', '经理')->sole();
    $retired = new BackendRole;
    $retired->forceFill(['name' => '管理员', 'system_key' => 'administrator', 'pages' => []])->save();
    $missingId = strtolower((string) Str::ulid());

    foreach ([$this->developer, $this->manager] as $actor) {
        $response = $this->actingAs($actor)->get($base.'/roles')->assertOk();

        foreach ([
            [$developerRole->id, 403],
            [$managerRole->id, 403],
            [$retired->id, 404],
            [$missingId, 404],
        ] as [$roleId, $status]) {
            $path = '/roles/'.$roleId;
            $response->assertDontSee('href="'.$path.'/delete"', false);
            $this->get($base.$path.'/delete')->assertStatus($status);
            $signed = URL::temporarySignedRoute($module.'.backend.roles.destroy', now()->addMinutes(5), [
                'role' => $roleId, 'confirmed_by' => $actor->id, 'confirmed_profile' => $profile->value,
            ], absolute: false);
            $this->deleteJson($base.$signed)->assertStatus($status);
        }
    }

    foreach ([$developerRole, $managerRole, $retired, $this->role, $this->otherRole] as $role) {
        $this->assertModelExists($role);
    }
    expect(Gate::forUser($this->developer)->allows($module.'.developer'))->toBeTrue()
        ->and(Gate::forUser($this->manager)->allows($module.'.manager'))->toBeTrue();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rolls back role deletion membership revocation and audit writes together when a failure occurs', function () {
    $base = 'https://shop.laravel.backend';
    $path = '/roles/'.$this->role->id;
    $signed = $this->actingAs($this->manager)->get($base.$path.'/delete')->assertOk()->viewData('deleteUrl');
    $before = DB::table('users')->orderBy('id')->get(['id', 'backend_role_id', 'is_role_admin'])->map(fn ($row) => (array) $row)->all();
    $auditBefore = DB::table('heji_database_audit')->count();
    $targetId = $this->role->id;
    $reachedAfterDelete = false;

    // Fail after the SQL DELETE and its foreign-key/trigger effects, while
    // still inside the controller's transaction. No real service is modified.
    Event::listen('eloquent.deleted: '.BackendRole::class, function (BackendRole $role) use ($targetId, &$reachedAfterDelete): void {
        if ($role->id === $targetId) {
            $reachedAfterDelete = true;
            throw new RuntimeException('Injected role deletion failure');
        }
    });

    $this->withoutExceptionHandling();
    expect(fn () => $this->delete($base.$signed))->toThrow(RuntimeException::class, 'Injected role deletion failure');

    expect($reachedAfterDelete)->toBeTrue();
    $this->assertModelExists($this->role);
    $this->assertModelExists($this->otherRole);
    expect(DB::table('users')->orderBy('id')->get(['id', 'backend_role_id', 'is_role_admin'])->map(fn ($row) => (array) $row)->all())->toBe($before)
        ->and(DB::table('heji_database_audit')->count())->toBe($auditBefore)
        ->and(Gate::forUser($this->firstAdmin)->allows('shop.roles.manage'))->toBeTrue()
        ->and(Gate::forUser($this->member)->allows('shop.backend.categories.edit'))->toBeTrue();
});

it('escapes the name of a role with no members and keeps deletion routes gated signed and session blocked', function () {
    $name = '<script>alert(1)</script>';
    $role = BackendRole::query()->create(['name' => $name, 'pages' => []]);
    $base = 'https://shop.laravel.backend';
    $path = '/roles/'.$role->id;
    $usersBefore = User::query()->count();

    $confirmation = $this->actingAs($this->developer)->get($base.$path.'/delete')
        ->assertOk()->assertSee($name)->assertDontSee($name, false);
    $this->delete($base.$confirmation->viewData('deleteUrl'))->assertStatus(303);
    $this->assertModelMissing($role);
    expect(User::query()->count())->toBe($usersBefore);

    foreach (['shop', 'stock', 'recipe'] as $module) {
        $confirm = Route::getRoutes()->getByName($module.'.backend.roles.confirm-deletion');
        $destroy = Route::getRoutes()->getByName($module.'.backend.roles.destroy');
        expect($confirm)->not->toBeNull()
            ->and($destroy)->not->toBeNull()
            ->and($confirm->methods())->toContain('GET')->not->toContain('DELETE')
            ->and($destroy->methods())->toBe(['DELETE'])
            ->and($confirm->gatherMiddleware())->toContain('can:'.$module.'.roles.delete')
            ->and($destroy->gatherMiddleware())->toContain('can:'.$module.'.roles.delete', 'signed:relative')
            ->and($destroy->locksFor())->toBeGreaterThan(0);
    }
});

it('requires a fresh signed confirmation whenever the role permission or membership state differs on every backend', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $path = '/roles/'.$this->role->id;
    $this->actingAs($this->manager);

    $confirmation = $this->get($base.$path.'/delete')->assertOk();
    $signed = $confirmation->viewData('deleteUrl');

    // Use real authorized endpoints to change the role after confirmation.
    $editor = $this->get($base.$path)->assertOk();
    $this->patch($base.$path, [
        'pages' => ['home', 'categories.index'],
        'permission_revision' => $editor->viewData('permissionRevision'),
    ])->assertStatus(303);
    $this->deleteJson($base.$signed)->assertStatus(409);
    $this->assertModelExists($this->role);
    expect($this->role->fresh()->pages)->toBe(['home', 'categories.index']);

    $signed = $this->get($base.$path.'/delete')->assertOk()->viewData('deleteUrl');
    $this->post($base.$path.'/membership', [
        'operation' => 'assign', 'username' => $this->unassigned->username,
    ])->assertStatus(303);
    $this->deleteJson($base.$signed)->assertStatus(409);
    expect($this->unassigned->fresh()->backend_role_id)->toBe($this->role->id);

    $confirmation = $this->get($base.$path.'/delete')->assertOk();
    expect($confirmation->viewData('memberCount'))->toBe(4);
    $signed = $confirmation->viewData('deleteUrl');

    // A transfer out of this role is also a membership change.
    $this->post($base.'/roles/'.$this->otherRole->id.'/membership', [
        'operation' => 'assign', 'username' => $this->member->username,
    ])->assertStatus(303);
    $this->deleteJson($base.$signed)->assertStatus(409);
    expect($this->member->fresh()->backend_role_id)->toBe($this->otherRole->id);

    $signed = $this->get($base.$path.'/delete')->assertOk()->viewData('deleteUrl');
    $this->patch($base.$path.'/administrator', [
        'operation' => 'revoke', 'account_id' => $this->firstAdmin->id,
    ])->assertStatus(303);
    $this->deleteJson($base.$signed)->assertStatus(409);
    expect($this->firstAdmin->fresh()->is_role_admin)->toBeFalse()
        ->and($this->secondAdmin->fresh()->is_role_admin)->toBeTrue();

    $confirmation = $this->get($base.$path.'/delete')->assertOk();
    expect($confirmation->viewData('memberCount'))->toBe(3)
        ->and($confirmation->viewData('administratorCount'))->toBe(1);
    $signed = $confirmation->viewData('deleteUrl');

    // Replace a member with another account without changing the total.
    // A count-only confirmation would incorrectly accept this old link.
    $this->post($base.$path.'/membership', [
        'operation' => 'remove', 'username' => $this->unassigned->username,
        'account_id' => $this->unassigned->id,
    ])->assertStatus(303);
    $replacement = User::factory()->create();
    $this->post($base.$path.'/membership', [
        'operation' => 'assign', 'username' => $replacement->username,
    ])->assertStatus(303);

    $before = DB::table('users')->orderBy('id')->get(['id', 'backend_role_id', 'is_role_admin'])
        ->map(fn ($row) => (array) $row)->all();
    $audit = DB::table('heji_database_audit')->whereIn('source_table', ['users', 'backend_roles']);
    $auditBefore = (clone $audit)->count();

    $this->deleteJson($base.$signed)->assertStatus(409);
    $this->assertModelExists($this->role);
    expect(DB::table('users')->orderBy('id')->get(['id', 'backend_role_id', 'is_role_admin'])
        ->map(fn ($row) => (array) $row)->all())->toBe($before)
        ->and((clone $audit)->count())->toBe($auditBefore);

    $fresh = $this->get($base.$path.'/delete')->assertOk();
    expect($fresh->viewData('memberCount'))->toBe(3)
        ->and($fresh->viewData('deleteUrl'))->not->toBe($signed);
    $this->delete($base.$fresh->viewData('deleteUrl'))->assertStatus(303);
    $this->assertModelMissing($this->role);
    $this->assertModelExists($replacement);
    expect($replacement->fresh()->backend_role_id)->toBeNull()
        ->and($this->member->fresh()->backend_role_id)->toBe($this->otherRole->id);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects legacy and malformed signed revisions and permits deletion after unrelated changes', function () {
    $base = 'https://shop.laravel.backend';
    $path = '/roles/'.$this->role->id;
    $this->actingAs($this->developer);
    $parameters = [
        'role' => $this->role->id,
        'confirmed_by' => $this->developer->id,
        'confirmed_profile' => SiteProfile::ShopDev->value,
    ];

    foreach ([[], ['deletion_revision' => 'invalid'], ['deletion_revision' => str_repeat('0', 64)]] as $index => $extra) {
        $signed = URL::temporarySignedRoute('shop.backend.roles.destroy', now()->addMinutes(5),
            [...$parameters, ...$extra], absolute: false);
        $this->deleteJson($base.$signed)->assertStatus($index === 2 ? 409 : 403);
        $this->assertModelExists($this->role);
    }

    $confirmation = $this->get($base.$path.'/delete')->assertOk();
    $signed = $confirmation->viewData('deleteUrl');

    $this->otherRole->update(['pages' => ['home']]);
    $this->foreign->forceFill(['is_role_admin' => false])->save();
    User::factory()->create();

    // Changes outside the selected role must not invalidate confirmation.
    $this->delete($base.$signed)->assertStatus(303);
    $this->assertModelMissing($this->role);
    $this->assertModelExists($this->otherRole);
    expect($this->foreign->fresh()->backend_role_id)->toBe($this->otherRole->id);
});

it('checks members beyond the first snapshot batch and detects verification changes', function () {
    $base = 'https://shop.laravel.backend';
    $path = '/roles/'.$this->role->id;
    User::factory()->count(250)->create(['backend_role_id' => $this->role->id]);
    $last = User::factory()->create(['backend_role_id' => $this->role->id]);

    $confirmation = $this->actingAs($this->developer)->get($base.$path.'/delete')->assertOk();
    expect($confirmation->viewData('memberCount'))->toBe(254)
        ->and($confirmation->viewData('administratorCount'))->toBe(2);
    $signed = $confirmation->viewData('deleteUrl');

    User::query()->whereKey($last->id)->update(['email_verified_at' => null]);
    $this->deleteJson($base.$signed)->assertStatus(409);
    $this->assertModelExists($this->role);
    expect($last->fresh()->backend_role_id)->toBe($this->role->id);

    $fresh = $this->get($base.$path.'/delete')->assertOk();
    expect($fresh->viewData('memberCount'))->toBe(254)
        ->and($fresh->viewData('deleteUrl'))->not->toBe($signed);

    $before = User::query()->count();
    $this->delete($base.$fresh->viewData('deleteUrl'))->assertStatus(303);
    $this->assertModelMissing($this->role);
    expect(User::query()->count())->toBe($before)
        ->and($last->fresh()->backend_role_id)->toBeNull();
});
