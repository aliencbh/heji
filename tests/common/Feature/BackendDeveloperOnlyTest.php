<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\BackendAccess;
use App\common\Services\BackendPages;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    // PostgreSQL sequences can advance across rolled-back tests.
    $first = User::factory()->create();
    $this->developer = $first->id === User::DEVELOPER_ID
        ? $first
        : User::factory()->create(['id' => User::DEVELOPER_ID]);

    $this->manager = BackendRole::query()->where('name', '经理')->sole();
    // The old administrator flag is inert. Both fixtures have an ordinary
    // business role; neither has the reserved manager identity.
    $this->administrator = User::factory()->create([
        'is_site_admin' => true,
        'backend_role_id' => $this->manager->id,
    ]);
    $this->member = User::factory()->create(['backend_role_id' => $this->manager->id]);

    $this->reserved = ['roles', 'database-audit', 'error-logs', 'test-logs', 'database-backups', 'server-status'];
    $this->legacy = [
        'roles.index', 'roles.create', 'roles.edit', 'roles.delete',
        'database-audit.index', 'database-audit.delete',
        'error-logs.index', 'error-logs.create', 'error-logs.delete',
        'test-logs.index', 'test-logs.create', 'test-logs.delete',
        'database-backups.index', 'database-backups.create', 'database-backups.edit',
        'database-backups.download', 'database-backups.delete',
        'server-status.index', 'server-status.network-test',
    ];

    // Simulate permissions saved before developer-only pages were excluded.
    $pages = ['home', 'categories.index', ...$this->legacy, 'retired.index'];
    $this->manager->update(['pages' => $pages]);
});

it('denies legacy developer abilities to administrators and role members while preserving ordinary permissions', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $access = app(BackendAccess::class);

    foreach ([$this->administrator, $this->member] as $user) {
        expect($access->isDeveloper($user))->toBeFalse()
            ->and($access->allows($user, 'home'))->toBeTrue()
            ->and($access->allows($user, 'categories.index'))->toBeTrue()
            ->and($access->allows($user, 'categories.delete'))->toBeFalse()
            ->and(Gate::forUser($user)->allows($module.'.developer'))->toBeFalse();

        foreach ([...$this->legacy, 'retired.index', 'roles', 'developer'] as $permission) {
            expect($access->allows($user, $permission))->toBeFalse()
                ->and(Gate::forUser($user)->allows($module.'.backend.'.$permission))->toBeFalse();
        }

        $this->actingAs($user)->get('https://'.$module.'.laravel.backend/')
            ->assertOk()
            ->assertDontSee('data-sidebar-group="developer"', false);
    }

    expect($access->isDeveloper($this->developer))->toBeTrue()
        ->and(Gate::forUser($this->developer)->allows($module.'.developer'))->toBeTrue();

    foreach ($this->legacy as $permission) {
        expect($access->allows($this->developer, $permission))->toBeTrue()
            ->and(Gate::forUser($this->developer)->allows($module.'.backend.'.$permission))->toBeTrue();
    }

    foreach (array_diff(['shop', 'stock', 'recipe'], [$module]) as $other) {
        expect(Gate::forUser($this->developer)->allows($other.'.developer'))->toBeFalse()
            ->and(Gate::forUser($this->developer)->allows($other.'.backend.roles.index'))->toBeFalse();
    }

    $this->actingAs($this->developer)->get('https://'.$module.'.laravel.backend/')
        ->assertOk()
        ->assertSee('data-sidebar-group="developer"', false);

    // Do not trust a stale, previously verified in-memory developer model.
    User::query()->whereKey(User::DEVELOPER_ID)->update(['email_verified_at' => null]);
    expect($access->isDeveloper($this->developer))->toBeFalse()
        ->and($access->allows($this->developer, 'roles.index'))->toBeFalse()
        ->and(Gate::forUser($this->developer)->allows($module.'.developer'))->toBeFalse();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('protects every registered developer endpoint including signed destructive actions', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $prefix = $module.'.backend.';
    $endpoints = [];
    $groups = [];

    foreach (Route::getRoutes() as $route) {
        $name = $route->getName();

        if (! is_string($name) || ! str_starts_with($name, $prefix)) {
            continue;
        }

        $page = Str::before(Str::after($name, $prefix), '.');

        if (! in_array($page, $this->reserved, true)) {
            continue;
        }

        $groups[$page] = true;
        $middleware = $route->gatherMiddleware();
        $ability = match ($name) {
            $prefix.'roles.index' => $module.'.roles.manage',
            $prefix.'roles.store' => $module.'.roles.create',
            $prefix.'roles.edit' => $module.'.roles.view,role',
            $prefix.'roles.update' => $module.'.roles.permissions,role',
            $prefix.'roles.membership' => $module.'.roles.membership,role',
            $prefix.'roles.confirm-deletion',
            $prefix.'roles.destroy' => $module.'.roles.delete',
            $prefix.'roles.administrator.edit',
            $prefix.'roles.administrator.update' => $module.'.roles.administrator',
            default => $module.'.developer',
        };
        expect($middleware)->toContain('can:'.$ability);

        $parameters = [];
        foreach ($route->parameterNames() as $parameter) {
            $parameters[$parameter] = match ($parameter) {
                'role' => $this->manager->id,
                'source' => 'users',
                'entry' => 1,
                default => throw new LogicException('Unexpected developer route parameter: '.$parameter),
            };
        }

        $path = in_array('signed:relative', $middleware, true)
            ? URL::temporarySignedRoute($name, now()->addMinutes(10), $parameters, absolute: false)
            : route($name, $parameters, absolute: false);

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $endpoints[] = [$method, $base.$path, $ability];
        }
    }

    $actualGroups = array_keys($groups);
    $expectedGroups = $this->reserved;
    sort($actualGroups);
    sort($expectedGroups);
    expect($actualGroups)->toBe($expectedGroups);
    expect(count($endpoints))->toBeGreaterThanOrEqual(30);

    $this->get($base.'/roles')->assertRedirect($base.'/login');

    foreach ([$this->administrator, $this->member] as $user) {
        $this->actingAs($user);

        foreach ($endpoints as [$method, $url]) {
            $this->call($method, $url)->assertForbidden();
        }
    }

    $fixedManager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now(),
    ]);
    $this->actingAs($fixedManager);
    foreach ($endpoints as [$method, $url, $ability]) {
        if (in_array($ability, [$module.'.developer', $module.'.roles.permissions,role', $module.'.roles.membership,role'], true)) {
            $this->call($method, $url)->assertForbidden();
        }
    }

    $this->assertModelExists($this->manager);
    $this->assertModelExists($this->member);
    expect($this->member->fresh()->backend_role_id)->toBe($this->manager->id);

    $this->actingAs($this->developer)->get($base.'/roles')->assertOk();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('removes developer checkboxes and rejects forged permission submissions on each backend', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/roles/'.$this->manager->id;
    $before = $this->manager->fresh()->pages;

    $response = $this->actingAs($this->developer)->get($url)
        ->assertOk()
        ->assertSee('name="pages[]"', false)
        ->assertSee('value="home"', false)
        ->assertSee('value="categories.index"', false);

    foreach ($this->legacy as $permission) {
        $response->assertDontSee('value="'.$permission.'"', false);

        $this->patchJson($url, ['pages' => [$permission]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pages.0');

        expect($this->manager->fresh()->pages)->toBe($before);
    }

    // Saving an allowed set also replaces old, now-unassignable values.
    $allowed = ['home', 'categories.index', 'categories.edit'];
    $this->patch($url, ['pages' => $allowed])->assertStatus(303)->assertRedirect($url);
    expect($this->manager->fresh()->pages)->toBe($allowed)
        ->and(BackendPages::labels())->toHaveKeys($allowed);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);

it('denies unsaved accounts and accounts with a forged developer role', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $access = app(BackendAccess::class);
    $unsaved = new User;
    $unsaved->forceFill(['id' => User::DEVELOPER_ID, 'email_verified_at' => now()]);

    expect($access->isDeveloper($unsaved))->toBeFalse()
        ->and($access->allows($unsaved, 'roles.index'))->toBeFalse();

    $role = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
    $role->update(['pages' => ['home', ...$this->legacy]]);
    $this->member->forceFill(['backend_role_id' => $role->id])->save();

    expect($access->isDeveloper($this->member))->toBeFalse()
        ->and($access->allows($this->member, 'home'))->toBeFalse()
        ->and($access->allows($this->member, 'roles.index'))->toBeFalse()
        ->and(Gate::forUser($this->member)->allows('shop.developer'))->toBeFalse();

    $this->actingAs($this->member)->get('https://shop.laravel.backend/roles')->assertForbidden();
});
