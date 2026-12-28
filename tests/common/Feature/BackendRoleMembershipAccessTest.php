<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendPages;
use App\common\Services\RoleMemberships;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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
    $this->admin = User::factory()->create([
        'username' => 'finance_admin_one', 'backend_role_id' => $this->role->id, 'is_role_admin' => true,
    ]);
    $this->secondAdmin = User::factory()->create([
        'username' => 'finance_admin_two', 'backend_role_id' => $this->role->id, 'is_role_admin' => true,
    ]);
    $this->member = User::factory()->create([
        'username' => 'finance_member_one', 'backend_role_id' => $this->role->id,
    ]);
    $this->foreign = User::factory()->create([
        'username' => 'warehouse_member_one', 'backend_role_id' => $this->otherRole->id,
    ]);
    $this->unassigned = User::factory()->create(['username' => 'unassigned_member_one']);
    $this->service = app(RoleMemberships::class);
    $this->base = 'https://shop.laravel.backend';
    $this->url = $this->base.'/roles/'.$this->role->id;
});

it('shows the correct member list and removal controls for each authorized identity on all backends', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles/'.$this->role->id;

    foreach ([$this->developer, $this->manager, $this->admin, $this->secondAdmin] as $actor) {
        expect(Gate::forUser($actor)->allows($module.'.roles.membership', [$this->role->id]))->toBeTrue();
        $response = $this->actingAs($actor)->get($url)->assertOk()
            ->assertSee('分配此角色')->assertSee('已分配账号')->assertSee('共 3 个账号')
            ->assertHeaderContains('Cache-Control', 'no-store');

        $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
        $main = $html->querySelector('main#backend-content');
        $section = $main->querySelector('section[aria-labelledby="backend-role-members-heading"]');
        expect($section)->not->toBeNull()
            ->and($section->querySelectorAll('tbody tr')->length)->toBe(3)
            ->and($section->querySelector('form input[name="_token"]'))->not->toBeNull();

        $global = $actor->is($this->developer) || $actor->is($this->manager);
        expect($section->querySelectorAll('form[data-confirm-role-removal]')->length)->toBe($global ? 3 : 1);
        foreach ([$this->admin, $this->secondAdmin, $this->member] as $member) {
            expect($section->textContent)->toContain($member->username);
            $form = $section->querySelector('form[data-confirm-role-removal="'.$member->username.'"]');
            if ($global || ! $member->is_role_admin) {
                expect($form)->not->toBeNull()
                    ->and($form->querySelector('input[name="account_id"]')->getAttribute('value'))->toBe((string) $member->id)
                    ->and($form->querySelector('input[name="_token"]'))->not->toBeNull();
            } else {
                expect($form)->toBeNull();
            }
        }

        $body = $html->saveHtml($main);
        foreach ([$this->admin, $this->secondAdmin, $this->member, $this->foreign, $this->unassigned, $this->developer, $this->manager] as $account) {
            expect($body)->not->toContain(e($account->email));
        }
        expect($body)->not->toContain(e($this->foreign->username))
            ->not->toContain(e($this->unassigned->username));
        expect($response->viewData('members')->getCollection()->pluck('id')->sort()->values()->all())
            ->toBe(collect([$this->admin->id, $this->secondAdmin->id, $this->member->id])->sort()->values()->all());
    }

    $this->actingAs($this->member)->get($base.'/')->assertOk()->assertDontSee('href="/roles"', false);
    $this->get($url)->assertForbidden();
    $this->postJson($url.'/membership', ['operation' => 'assign', 'username' => $this->unassigned->username])
        ->assertForbidden();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('allows both scoped administrators to enroll verified unassigned users and remove ordinary own-role members', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/roles/'.$this->role->id;
    $before = User::query()->count();

    $this->actingAs($this->admin)->post($url.'/membership', [
        'operation' => 'assign',
        'username' => strtoupper($this->unassigned->username),
        'backend_role_id' => $this->otherRole->id,
        'is_role_admin' => true,
        'manager_confirmed_at' => now()->toDateTimeString(),
    ])->assertStatus(303)->assertRedirect($url)
        ->assertSessionHas('role_status', '已分配账号角色。');

    expect($this->unassigned->fresh()->backend_role_id)->toBe($this->role->id)
        ->and($this->unassigned->fresh()->is_role_admin)->toBeFalse()
        ->and($this->unassigned->fresh()->manager_confirmed_at)->toBeNull()
        ->and(Gate::forUser($this->unassigned)->allows($module.'.backend.categories.index'))->toBeTrue()
        ->and(Gate::forUser($this->unassigned)->allows($module.'.roles.manage'))->toBeFalse();

    $this->actingAs($this->secondAdmin)->post($url.'/membership', [
        'operation' => 'assign', 'username' => $this->unassigned->username,
    ])->assertStatus(303);

    $this->get($url)->assertOk()->assertSee('共 4 个账号')->assertSee($this->unassigned->username);
    $this->post($url.'/membership', [
        'operation' => 'remove', 'username' => $this->unassigned->username, 'account_id' => $this->unassigned->id,
    ])->assertStatus(303)->assertRedirect($url)->assertSessionHas('role_status', '已移除账号角色。');

    $this->assertModelExists($this->unassigned);
    expect($this->unassigned->fresh()->backend_role_id)->toBeNull()
        ->and(Gate::forUser($this->unassigned)->allows($module.'.backend.categories.index'))->toBeFalse()
        ->and($this->admin->fresh()->is_role_admin)->toBeTrue()
        ->and($this->secondAdmin->fresh()->is_role_admin)->toBeTrue()
        ->and(User::query()->count())->toBe($before);

    $this->get($url)->assertOk()->assertSee('共 3 个账号')->assertDontSee($this->unassigned->username);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('blocks scoped administrators from stealing other roles members or changing any administrator grant', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles/'.$this->role->id.'/membership';
    $this->foreign->forceFill(['is_role_admin' => true])->save();
    $other = User::factory()->create(['backend_role_id' => $this->otherRole->id]);

    // Capture the actual persisted membership and administrator state.
    $before = DB::table('users')->orderBy('id')->get(['id', 'backend_role_id', 'is_role_admin'])->map(fn ($row) => (array) $row)->all();

    $this->actingAs($this->admin);
    foreach ([$this->admin, $this->secondAdmin, $this->foreign, $other] as $target) {
        $this->postJson($url, ['operation' => 'assign', 'username' => $target->username])->assertForbidden();
        $this->postJson($url, [
            'operation' => 'remove', 'username' => $target->username, 'account_id' => $target->id,
        ])->assertForbidden();
    }

    $this->postJson($base.'/roles/'.$this->otherRole->id.'/membership', [
        'operation' => 'assign', 'username' => $this->unassigned->username,
    ])->assertForbidden();

    foreach ([$this->developer, $this->manager] as $target) {
        $this->postJson($url, ['operation' => 'assign', 'username' => $target->username])
            ->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    foreach (array_diff(['shop', 'stock', 'recipe'], [$module]) as $otherModule) {
        expect(Gate::forUser($this->admin)->allows($otherModule.'.roles.membership', [$this->role->id]))->toBeFalse();
        $this->postJson('https://'.$otherModule.'.laravel.backend/roles/'.$this->role->id.'/membership', [
            'operation' => 'assign', 'username' => $this->unassigned->username,
        ])->assertNotFound();
    }

    expect(DB::table('users')->orderBy('id')->get(['id', 'backend_role_id', 'is_role_admin'])->map(fn ($row) => (array) $row)->all())
        ->toBe($before);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('allows global managers to transfer and remove business members without transferring administrator privileges', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/roles/'.$this->role->id.'/membership';
    $this->foreign->forceFill(['is_role_admin' => true])->save();

    $this->actingAs($this->manager)->post($url, [
        'operation' => 'assign', 'username' => $this->foreign->username,
    ])->assertStatus(303);

    expect($this->foreign->fresh()->backend_role_id)->toBe($this->role->id)
        ->and($this->foreign->fresh()->is_role_admin)->toBeFalse()
        ->and(Gate::forUser($this->foreign)->allows($module.'.roles.manage'))->toBeFalse();

    // Reassigning an administrator to the same role is idempotent.
    $this->post($url, ['operation' => 'assign', 'username' => $this->admin->username])->assertStatus(303);
    expect($this->admin->fresh()->is_role_admin)->toBeTrue();

    $this->post($url, [
        'operation' => 'remove', 'username' => $this->admin->username, 'account_id' => $this->admin->id,
    ])->assertStatus(303);

    $this->assertModelExists($this->admin);
    expect($this->admin->fresh()->backend_role_id)->toBeNull()
        ->and($this->admin->fresh()->is_role_admin)->toBeFalse()
        ->and($this->secondAdmin->fresh()->is_role_admin)->toBeTrue();

    $this->actingAs($this->developer)->post($base.'/roles/'.$this->otherRole->id.'/membership', [
        'operation' => 'assign', 'username' => $this->secondAdmin->username,
    ])->assertStatus(303);
    expect($this->secondAdmin->fresh()->backend_role_id)->toBe($this->otherRole->id)
        ->and($this->secondAdmin->fresh()->is_role_admin)->toBeFalse();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('validates missing accounts unverified email stale row IDs and malformed input without changing membership', function () {
    $url = $this->url.'/membership';
    $unverified = User::factory()->unverified()->create();
    $this->actingAs($this->admin);

    $this->from($this->url)->post($url, ['operation' => 'assign', 'username' => 'missing_role_member'])
        ->assertRedirect($this->url)->assertSessionHasErrors(['username' => '找不到账号']);
    $this->postJson($url, ['operation' => 'assign', 'username' => 'missing_role_member'])
        ->assertUnprocessable()->assertJsonPath('errors.username.0', '找不到账号');
    $this->postJson($url, ['operation' => 'assign', 'username' => $unverified->username])
        ->assertUnprocessable()->assertJsonPath('errors.username.0', '请先完成账号邮箱验证。');

    $this->postJson($url, ['operation' => 'remove', 'username' => $this->member->username])
        ->assertUnprocessable()->assertJsonValidationErrors('account_id');
    $this->postJson($url, [
        'operation' => 'remove', 'username' => $this->member->username, 'account_id' => $this->secondAdmin->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('username');

    foreach ([0, -1, 'invalid', [3], null] as $id) {
        $this->postJson($url, [
            'operation' => 'remove', 'username' => $this->member->username, 'account_id' => $id,
        ])->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }
    $this->postJson($url, [
        'operation' => 'assign', 'username' => $this->unassigned->username, 'account_id' => $this->member->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('account_id');
    $this->postJson($url, ['operation' => 'grant-admin', 'username' => $this->member->username])
        ->assertUnprocessable()->assertJsonValidationErrors('operation');
    $this->postJson($url, ['operation' => 'assign', 'username' => ['invalid']])
        ->assertUnprocessable()->assertJsonValidationErrors('username');

    expect($unverified->fresh()->backend_role_id)->toBeNull()
        ->and($this->unassigned->fresh()->backend_role_id)->toBeNull()
        ->and($this->member->fresh()->backend_role_id)->toBe($this->role->id)
        ->and($this->secondAdmin->fresh()->is_role_admin)->toBeTrue();
});

it('protects fixed roles and reserved accounts from delegated membership changes', function () {
    $fixed = BackendRole::query()->where('name', '经理')->sole();
    $developerRole = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
    $fixedMember = User::factory()->create(['backend_role_id' => $fixed->id]);
    $this->actingAs($this->manager);

    foreach ([$fixed, $developerRole] as $role) {
        $url = $this->base.'/roles/'.$role->id;
        $this->get($url)->assertOk()->assertDontSee('分配此角色')->assertDontSee('已分配账号');
        $this->postJson($url.'/membership', [
            'operation' => 'assign', 'username' => $this->unassigned->username,
        ])->assertForbidden();
    }
    $this->postJson($this->url.'/membership', [
        'operation' => 'assign', 'username' => $fixedMember->username,
    ])->assertForbidden();

    foreach ([$this->developer, $this->manager] as $actor) {
        $this->actingAs($actor);
        foreach ([$this->developer, $this->manager] as $reserved) {
            $this->postJson($this->url.'/membership', [
                'operation' => 'assign', 'username' => $reserved->username,
            ])->assertUnprocessable()->assertJsonValidationErrors('username');
        }
    }

    // The preceding loop ends with the manager authenticated. Explicitly
    // switch back to the developer for this developer-only operation.
    // Membership in the manager role never confers the reserved identity.
    $this->actingAs($this->developer)->post($this->base.'/roles/'.$fixed->id.'/membership', [
        'operation' => 'assign', 'username' => $this->unassigned->username,
    ])->assertStatus(303);
    expect($this->unassigned->fresh()->backend_role_id)->toBe($fixed->id)
        ->and(Gate::forUser($this->unassigned)->allows('shop.manager'))->toBeFalse()
        ->and($fixedMember->fresh()->backend_role_id)->toBe($fixed->id);

    $this->actingAs($this->developer)->postJson($this->base.'/roles/'.$developerRole->id.'/membership', [
        'operation' => 'assign', 'username' => $this->unassigned->username,
    ])->assertForbidden();

    // A manager cannot remove a member from the protected manager role.
    $this->actingAs($this->manager)->postJson($this->base.'/roles/'.$fixed->id.'/membership', [
        'operation' => 'remove',
        'username' => $this->unassigned->username,
        'account_id' => $this->unassigned->id,
    ])->assertForbidden();
    expect($this->unassigned->fresh()->backend_role_id)->toBe($fixed->id);

    // Retain the legacy developer-only removal request without an ID.
    $this->actingAs($this->developer)->post($this->base.'/roles/'.$fixed->id.'/membership', [
        'operation' => 'remove', 'username' => $this->unassigned->username,
    ])->assertStatus(303);
    expect($this->unassigned->fresh()->backend_role_id)->toBeNull();
});

it('rechecks persisted service authorization after revocation and rejects anonymous or forged identities', function () {
    $url = $this->url.'/membership';
    $payload = ['operation' => 'assign', 'username' => $this->unassigned->username];
    $this->postJson($url, $payload)->assertUnauthorized();

    $this->member->forceFill(['id' => $this->admin->id, 'is_role_admin' => true]);
    expect(fn () => $this->service->members($this->member, 'shop', $this->role))->toThrow(AuthorizationException::class);
    expect(fn () => $this->service->change($this->member, 'shop', $this->role->id, 'assign', $this->unassigned->username, null))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $this->service->change($this->manager, 'stock', $this->role->id, 'assign', $this->unassigned->username, null))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $this->service->change($this->admin, 'shop', $this->role->id, 'remove', $this->member->username, null))
        ->toThrow(ValidationException::class);
    expect(fn () => $this->service->change($this->admin, 'shop', $this->role->id, 'invalid', $this->member->username, null))
        ->toThrow(HttpException::class);

    $this->actingAs($this->admin)->get($this->url)->assertOk();
    User::query()->whereKey($this->admin->id)->update(['is_role_admin' => false]);
    $this->postJson($url, $payload)->assertForbidden();
    $this->get($this->url)->assertForbidden();

    $this->actingAs($this->manager);
    User::query()->whereKey(User::MANAGER_ID)->update(['manager_confirmed_at' => null]);
    $this->postJson($url, $payload)->assertForbidden();
    expect($this->unassigned->fresh()->backend_role_id)->toBeNull();
});

it('paginates own members without leaking other roles or reserved accounts', function () {
    for ($i = 1; $i <= 25; $i++) {
        User::factory()->create([
            'username' => sprintf('finance_extra_%02d', $i),
            'backend_role_id' => $this->role->id,
        ]);
    }

    // Simulate old, inconsistent membership data on reserved accounts.
    User::query()->whereKey(User::DEVELOPER_ID)->update(['backend_role_id' => $this->role->id]);
    User::query()->whereKey(User::MANAGER_ID)->update(['backend_role_id' => $this->role->id]);

    $this->actingAs($this->admin);
    $first = $this->get($this->url)->assertOk()->assertSee('共 28 个账号')->viewData('members');
    $second = $this->get($this->url.'?members_page=2')->assertOk()->assertSee('共 28 个账号')->viewData('members');
    expect($first->count())->toBe(25)
        ->and($second->count())->toBe(3)
        ->and($second->firstItem())->toBe(26)
        ->and($first->total())->toBe(28);
    $ids = $first->getCollection()->pluck('id')->merge($second->getCollection()->pluck('id'))->all();
    expect(array_unique($ids))->toHaveCount(28)
        ->not->toContain(User::DEVELOPER_ID)
        ->not->toContain(User::MANAGER_ID)
        ->not->toContain($this->foreign->id);
});

it('records membership changes in the existing audit and keeps the membership gate out of business permissions', function () {
    $this->actingAs($this->admin)->post($this->url.'/membership', [
        'operation' => 'assign', 'username' => $this->unassigned->username,
    ])->assertStatus(303);
    $this->post($this->url.'/membership', [
        'operation' => 'remove', 'username' => $this->unassigned->username, 'account_id' => $this->unassigned->id,
    ])->assertStatus(303);

    $audit = DB::table('heji_database_audit')->where('source_table', 'users')
        ->where('record_key', (string) $this->unassigned->id)->where('operation', 'UPDATE');

    expect((clone $audit)->whereRaw("after_data->>'backend_role_id' = ?", [$this->role->id])->exists())->toBeTrue()
        ->and((clone $audit)->whereRaw("before_data->>'backend_role_id' = ?", [$this->role->id])
            ->whereRaw("after_data->>'backend_role_id' IS NULL")->exists())->toBeTrue()
        ->and((clone $audit)->whereRaw("jsonb_exists(after_data, 'password')")->exists())->toBeFalse();

    Route::post('/test-role-membership-catalog/{role}', fn (): string => 'ok')
        ->middleware(['can:shop.backend.private-membership.index', 'can:shop.roles.membership,role'])
        ->name('shop.backend.private-membership.index');

    expect(BackendPages::labels())->not->toHaveKey('roles.membership')
        ->not->toHaveKey('private-membership.index');
});
