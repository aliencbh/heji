<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->manager = BackendRole::query()->where('name', '经理')->sole();
    $this->warehouse = BackendRole::query()->where('name', '仓库')->sole();
    $this->developerRole = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
    $this->rolesUrl = 'https://shop.laravel.backend/roles';
    $this->developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $this->fixedManager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'username' => 'role-list-fixed-manager',
        'manager_confirmed_at' => now(),
    ]);
    $this->ordinary = User::factory()->create(['username' => 'role-list-ordinary']);
});

it('lists only manageable explicit members with separate csrf protected row forms on each backend', function (SiteProfile $profile, string $module, string $other) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/roles/'.$this->manager->id;
    $alpha = User::factory()->create([
        'username' => 'list-alpha',
        'backend_role_id' => $this->manager->id,
        'is_site_admin' => true,
    ]);
    $beta = User::factory()->unverified()->create(['username' => 'list-beta', 'backend_role_id' => $this->manager->id]);
    $foreign = User::factory()->create(['username' => 'list-foreign', 'backend_role_id' => $this->warehouse->id]);

    // Even stale explicit memberships must not expose either reserved ID
    // as a manageable member. A retired administrator flag is not a grant.
    $this->developer->forceFill(['backend_role_id' => $this->manager->id])->save();
    $this->fixedManager->forceFill(['backend_role_id' => $this->manager->id])->save();

    $response = $this->actingAs($this->developer)->get($url)
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('已分配账号')
        ->assertSee('共 2 个账号')
        ->assertSeeInOrder([$alpha->username, $beta->username])
        ->assertSee('overflow-x-auto', false)
        ->assertSee('name="operation" value="assign"', false)
        ->assertSee('name="operation" value="remove"', false)
        ->assertSee('name="_token"', false)
        ->assertSee('data-confirm-role-removal="'.$alpha->username.'"', false)
        ->assertSee('data-confirm-role-removal="'.$beta->username.'"', false)
        ->assertSee('name="account_id" value="'.$alpha->id.'"', false)
        ->assertSee('name="account_id" value="'.$beta->id.'"', false)
        ->assertSee('data-role-removal-submit disabled', false)
        ->assertSee('backend-roles.js?v=2', false)
        ->assertDontSee('移除此角色')
        ->assertDontSee($foreign->username)
        ->assertDontSee($this->fixedManager->username)
        ->assertDontSee($this->ordinary->username)
        ->assertDontSee($alpha->email)
        ->assertDontSee($beta->email)
        ->assertDontSee('data-confirm-role-removal="'.$this->developer->username.'"', false)
        ->assertDontSee('data-confirm-role-removal="'.$this->fixedManager->username.'"', false);

    $members = $response->viewData('members');
    expect($members->getCollection()->pluck('id')->all())->toBe([$alpha->id, $beta->id])
        ->and($members->total())->toBe(2);

    // Inspect the actual member rows and their individual POST forms.
    $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
    $section = $html->querySelector('section[aria-labelledby="backend-role-members-heading"]');
    expect($section)->not->toBeNull()
        ->and($section->querySelectorAll('tbody tr')->length)->toBe(2);
    $forms = $section->querySelectorAll('form[data-confirm-role-removal]');
    expect($forms->length)->toBe(2);
    foreach ($forms as $index => $form) {
        $member = [$alpha, $beta][$index];
        expect($form->getAttribute('method'))->toBe('POST')
            ->and($form->getAttribute('action'))->toBe('/roles/'.$this->manager->id.'/membership')
            ->and($form->querySelector('input[name="username"]')?->getAttribute('value'))->toBe($member->username)
            ->and($form->querySelector('input[name="account_id"]')?->getAttribute('value'))->toBe((string) $member->id)
            ->and($form->querySelector('input[name="operation"]')?->getAttribute('value'))->toBe('remove')
            ->and($form->querySelector('input[name="_token"]')?->getAttribute('value') ?? '')->not->toBeEmpty()
            ->and($form->querySelector('button[data-role-removal-submit][disabled]'))->not->toBeNull();
    }

    $otherUrl = 'https://'.$other.'.laravel.backend/roles/'.$this->manager->id;
    $this->get($otherUrl)->assertNotFound();
    $this->post($otherUrl.'/membership', [
        'username' => $alpha->username,
        'account_id' => $alpha->id,
        'operation' => 'remove',
    ])->assertNotFound();
    expect($alpha->fresh()->backend_role_id)->toBe($this->manager->id)
        ->and($this->fixedManager->fresh()->backend_role_id)->toBe($this->manager->id)
        ->and($this->developer->fresh()->backend_role_id)->toBe($this->manager->id);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('shows an empty state and keeps the developer role protected', function () {
    $this->actingAs($this->developer)
        ->get($this->rolesUrl.'/'.$this->manager->id)
        ->assertOk()
        ->assertSee('暂无已分配账号')
        ->assertSee('共 0 个账号')
        ->assertDontSee('data-confirm-role-removal=', false);

    $this->get($this->rolesUrl.'/'.$this->developerRole->id)
        ->assertOk()
        ->assertDontSee('已分配账号')
        ->assertDontSee('data-confirm-role-removal=', false);
});

it('paginates role members in stable username order', function () {
    for ($index = 1; $index <= 26; $index++) {
        User::factory()->create([
            'username' => sprintf('list-page-%02d', $index),
            'backend_role_id' => $this->manager->id,
        ]);
    }

    $url = $this->rolesUrl.'/'.$this->manager->id;
    $first = $this->actingAs($this->developer)->get($url)
        ->assertOk()
        ->assertSee('list-page-01')
        ->assertSee('list-page-25')
        ->assertSee('共 26 个账号')
        ->assertDontSee('list-page-26')
        ->assertSee('members_page=2', false)
        ->viewData('members');

    expect($first->count())->toBe(25)
        ->and($first->total())->toBe(26)
        ->and($first->hasMorePages())->toBeTrue();

    $second = $this->get($url.'?members_page=2')
        ->assertOk()
        ->assertSee('list-page-26')
        ->assertDontSee('list-page-01')
        ->viewData('members');

    expect($second->count())->toBe(1)
        ->and($second->total())->toBe(26)
        ->and($second->firstItem())->toBe(26)
        ->and($second->hasMorePages())->toBeFalse();
});

it('refreshes the list after assignment and row removal without deleting accounts', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $member = User::factory()->create(['username' => 'list-remove-me']);
    $remaining = User::factory()->create(['username' => 'list-keep-me', 'backend_role_id' => $this->manager->id]);
    $url = 'https://'.$module.'.laravel.backend/roles/'.$this->manager->id;

    $this->actingAs($this->developer)
        ->post($url.'/membership', ['username' => $member->username, 'operation' => 'assign'])
        ->assertStatus(303)
        ->assertRedirect($url);

    $this->get($url)->assertOk()
        ->assertSee('共 2 个账号')
        ->assertSee('data-confirm-role-removal="'.$member->username.'"', false)
        ->assertSee('data-confirm-role-removal="'.$remaining->username.'"', false);

    $payload = ['username' => $member->username, 'account_id' => $member->id, 'operation' => 'remove'];

    $this->post($url.'/membership', $payload)->assertStatus(303)->assertRedirect($url);
    $this->assertModelExists($member);
    expect($member->fresh()->backend_role_id)->toBeNull()
        ->and($remaining->fresh()->backend_role_id)->toBe($this->manager->id);

    $this->get($url)->assertOk()
        ->assertSee('共 1 个账号')
        ->assertDontSee('data-confirm-role-removal="'.$member->username.'"', false)
        ->assertSee('data-confirm-role-removal="'.$remaining->username.'"', false);

    $this->postJson($url.'/membership', $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('username');
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('rejects mismatched account identifiers invalid identifiers and stale role memberships', function () {
    $member = User::factory()->create(['username' => 'list-target', 'backend_role_id' => $this->manager->id]);
    $other = User::factory()->create(['username' => 'list-other', 'backend_role_id' => $this->manager->id]);
    $url = $this->rolesUrl.'/'.$this->manager->id.'/membership';
    $payload = ['username' => $member->username, 'operation' => 'remove'];

    $this->actingAs($this->developer)
        ->postJson($url, $payload + ['account_id' => $other->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username')
        ->assertJsonPath('errors.username.0', '找不到可通过此页面调整角色的账号。');

    foreach ([0, -1, 'not-an-id', [$member->id]] as $invalid) {
        $this->postJson($url, $payload + ['account_id' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('account_id');
    }

    expect($member->fresh()->backend_role_id)->toBe($this->manager->id)
        ->and($other->fresh()->backend_role_id)->toBe($this->manager->id);

    $member->forceFill(['backend_role_id' => $this->warehouse->id])->save();
    $this->postJson($url, $payload + ['account_id' => $member->id])
        ->assertUnprocessable()->assertJsonValidationErrors('username');

    expect($member->fresh()->backend_role_id)->toBe($this->warehouse->id);
});

it('rejects unauthorized row removal and protects privileged accounts', function () {
    $member = User::factory()->create(['backend_role_id' => $this->manager->id]);
    $legacy = User::factory()->create([
        'backend_role_id' => $this->manager->id,
        'is_site_admin' => true,
    ]);
    $url = $this->rolesUrl.'/'.$this->manager->id;
    $payload = ['username' => $member->username, 'account_id' => $member->id, 'operation' => 'remove'];

    $this->get($url)->assertRedirect('https://shop.laravel.backend/login');
    $this->actingAs($this->ordinary)->get($url)->assertForbidden();
    $this->post($url.'/membership', $payload)->assertForbidden();
    $this->actingAs($legacy)->post($url.'/membership', $payload)->assertForbidden();

    // Protect the reserved IDs even if a stale role association exists.
    foreach ([$this->developer, $this->fixedManager] as $protected) {
        $protected->forceFill(['backend_role_id' => $this->manager->id])->save();
    }
    $confirmation = $this->fixedManager->fresh()->manager_confirmed_at->toISOString();

    $this->actingAs($this->developer);
    foreach ([$this->developer, $this->fixedManager] as $protected) {
        $this->postJson($url.'/membership', [
            'username' => $protected->username,
            'account_id' => $protected->id,
            'operation' => 'remove',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('username')
            ->assertJsonPath('errors.username.0', '找不到可通过此页面调整角色的账号。');

        $this->assertModelExists($protected);
        expect($protected->fresh()->backend_role_id)->toBe($this->manager->id);
    }

    $this->post($this->rolesUrl.'/'.$this->developerRole->id.'/membership', $payload)->assertForbidden();
    expect($member->fresh()->backend_role_id)->toBe($this->manager->id)
        ->and($legacy->fresh()->backend_role_id)->toBe($this->manager->id)
        ->and($this->fixedManager->fresh()->manager_confirmed_at->toISOString())->toBe($confirmation);
});

it('shows the exact missing account message for assignment on every backend', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/roles/'.$this->manager->id;
    $missing = 'missing-role-account';
    $payload = ['username' => $missing, 'operation' => 'assign'];

    $this->assertDatabaseMissing('users', ['username' => $missing]);
    $before = User::query()->orderBy('id')->pluck('backend_role_id', 'id')->all();

    $response = $this->actingAs($this->developer)
        ->from($url)
        ->post($url.'/membership', $payload)
        ->assertRedirect($url)
        ->assertSessionHasErrors(['username' => '找不到账号']);

    // Replay the encrypted session cookie to verify the real flashed error.
    $cookieName = (string) config('session.cookie');
    $sessionCookie = $response->getCookie($cookieName, false);
    expect($sessionCookie)->not->toBeNull();
    $this->withUnencryptedCookie($cookieName, $sessionCookie->getValue())
        ->get($url)
        ->assertOk()
        ->assertSee('找不到账号')
        ->assertDontSee('找不到可通过此页面调整角色的账号。');

    $this->get($url)
        ->assertOk()
        ->assertDontSee('找不到账号');

    $this->postJson($url.'/membership', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username')
        ->assertJsonPath('errors.username.0', '找不到账号');

    expect(User::query()->orderBy('id')->pluck('backend_role_id', 'id')->all())->toBe($before);
    $this->assertDatabaseMissing('users', ['username' => $missing]);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('preserves protected account and unverified email messages during assignment', function () {
    $unverified = User::factory()->unverified()->create(['username' => 'role-unverified']);
    $url = $this->rolesUrl.'/'.$this->manager->id.'/membership';
    $before = User::query()->orderBy('id')->pluck('backend_role_id', 'id')->all();

    $this->actingAs($this->developer);
    foreach ([$this->developer, $this->fixedManager] as $account) {
        $this->postJson($url, ['username' => $account->username, 'operation' => 'assign'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username')
            ->assertJsonPath('errors.username.0', '找不到可通过此页面调整角色的账号。');
    }

    // An occupied but unconfirmed manager ID is also reserved.
    $this->fixedManager->forceFill(['manager_confirmed_at' => null])->save();
    $this->postJson($url, ['username' => $this->fixedManager->username, 'operation' => 'assign'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username')
        ->assertJsonPath('errors.username.0', '找不到可通过此页面调整角色的账号。');

    $this->postJson($url, ['username' => $unverified->username, 'operation' => 'assign'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('username')
        ->assertJsonPath('errors.username.0', '请先完成账号邮箱验证。');

    expect(User::query()->orderBy('id')->pluck('backend_role_id', 'id')->all())->toBe($before)
        ->and($this->fixedManager->fresh()->manager_confirmed_at)->toBeNull();
});

it('does not disclose account lookup results to unauthorized users', function () {
    $url = $this->rolesUrl.'/'.$this->manager->id.'/membership';
    $payload = ['username' => 'missing-role-account', 'operation' => 'assign'];

    $this->actingAs($this->ordinary)
        ->postJson($url, $payload)
        ->assertForbidden()
        ->assertDontSee('找不到账号');
});

it('treats retired administrator flags as ordinary memberships on every backend', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $role = $this->warehouse;
    $role->update(['pages' => ['home']]);
    $url = $base.'/roles/'.$role->id;
    $legacy = User::factory()->create([
        'username' => 'role-list-legacy',
        'is_site_admin' => true,
    ]);
    $count = User::query()->count();

    expect($legacy->id)->toBeGreaterThan(User::MANAGER_ID)
        ->and(Gate::forUser($legacy)->allows($module.'.developer'))->toBeFalse()
        ->and(Gate::forUser($legacy)->allows($module.'.manager'))->toBeFalse()
        ->and(Gate::forUser($legacy)->allows($module.'.roles.manage'))->toBeFalse();

    $this->actingAs($legacy)->get($url)->assertForbidden();
    $this->postJson($url.'/membership', ['username' => $legacy->username, 'operation' => 'assign'])
        ->assertForbidden();
    expect($legacy->fresh()->backend_role_id)->toBeNull();

    $this->actingAs($this->fixedManager)
        ->post($url.'/membership', ['username' => $legacy->username, 'operation' => 'assign'])
        ->assertStatus(303)->assertRedirect($url);

    $fresh = $legacy->fresh();
    expect($fresh->backend_role_id)->toBe($role->id)
        ->and($fresh->is_role_admin)->toBeFalse()
        ->and(Gate::forUser($fresh)->allows($module.'.developer'))->toBeFalse()
        ->and(Gate::forUser($fresh)->allows($module.'.manager'))->toBeFalse()
        ->and(Gate::forUser($fresh)->allows($module.'.roles.manage'))->toBeFalse();

    $this->get($url)->assertOk()
        ->assertSee('共 1 个账号')
        ->assertSee('data-confirm-role-removal="'.$legacy->username.'"', false);

    $this->actingAs($legacy)->get($base.'/')->assertOk()->assertDontSee('href="/roles"', false);
    $this->get($url)->assertForbidden();
    $payload = ['username' => $legacy->username, 'account_id' => $legacy->id, 'operation' => 'remove'];
    $this->postJson($url.'/membership', $payload)->assertForbidden();

    $this->actingAs($this->developer)->post($url.'/membership', $payload)
        ->assertStatus(303)->assertRedirect($url);
    $this->assertModelExists($legacy);
    expect($legacy->fresh()->backend_role_id)->toBeNull()
        ->and($legacy->fresh()->is_role_admin)->toBeFalse()
        ->and(User::query()->count())->toBe($count);

    $this->get($url)->assertOk()
        ->assertSee('共 0 个账号')
        ->assertDontSee('data-confirm-role-removal="'.$legacy->username.'"', false);
    $this->actingAs($legacy)->get($base.'/')->assertForbidden();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);
