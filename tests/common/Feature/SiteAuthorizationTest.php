<?php

use App\common\Providers\SiteAuthorizationServiceProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('registers the provider and denies ordinary users', function () {
    config(['heji.profile' => 'shop.dev']);
    $user = User::factory()->create(['id' => User::MANAGER_ID + 1])->refresh();

    expect(app()->getProvider(SiteAuthorizationServiceProvider::class))->not->toBeNull()
        ->and(Gate::has(['shop.admin', 'stock.admin', 'recipe.admin']))->toBeTrue()
        ->and($user->is_site_admin)->toBeFalse()
        ->and($user->isFillable('is_site_admin'))->toBeFalse()
        ->and($user->toArray())->not->toHaveKey('is_site_admin')
        ->and(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();
});

it('allows only the verified developer through legacy and developer gates for the selected module', function (string $profile, string $module) {
    config(['heji.profile' => $profile]);
    $user = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $manager = User::factory()->create(['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]);
    $legacy = User::factory()->create(['id' => User::MANAGER_ID + 1]);
    $legacy->forceFill(['is_site_admin' => true])->save();

    foreach (['shop', 'stock', 'recipe'] as $candidate) {
        $matches = $candidate === $module;
        expect(Gate::forUser($user)->allows($candidate.'.admin'))->toBe($matches)
            ->and(Gate::forUser($user)->allows($candidate.'.developer'))->toBe($matches)
            ->and(Gate::forUser($manager)->allows($candidate.'.manager'))->toBe($matches)
            ->and(Gate::forUser($manager)->allows($candidate.'.backend.home'))->toBe($matches)
            ->and(Gate::forUser($manager)->allows($candidate.'.admin'))->toBeFalse()
            ->and(Gate::forUser($legacy)->allows($candidate.'.admin'))->toBeFalse()
            ->and(Gate::forUser($legacy)->allows($candidate.'.backend.home'))->toBeFalse();
    }
})->with([
    ['shop', 'shop'],
    ['shop.dev', 'shop'],
    ['stock', 'stock'],
    ['stock.dev', 'stock'],
    ['recipe', 'recipe'],
    ['recipe.dev', 'recipe'],
]);

it('denies all site gates without a valid selected profile', function (?string $profile) {
    config(['heji.profile' => $profile]);
    $user = User::factory()->create(['id' => User::DEVELOPER_ID]);

    foreach (['shop.admin', 'stock.admin', 'recipe.admin'] as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeFalse();
    }
})->with(['native' => [null], 'invalid' => ['../shop']]);

it('ignores forged in-memory admin and verification attributes and denies unsaved users', function () {
    config(['heji.profile' => 'shop.dev']);
    $user = User::factory()->unverified()->create(['id' => User::DEVELOPER_ID]);
    $user->forceFill(['is_site_admin' => true, 'email_verified_at' => now()]);
    expect(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();

    $unsaved = new User;
    $unsaved->forceFill(['id' => $user->id, 'is_site_admin' => true, 'email_verified_at' => now()]);
    expect(Gate::forUser($unsaved)->allows('shop.admin'))->toBeFalse();
});

it('uses current database privileges instead of stale user attributes', function () {
    config(['heji.profile' => 'shop.dev']);
    $user = User::factory()->create(['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]);
    expect(Gate::forUser($user)->allows('shop.manager'))->toBeTrue()
        ->and(Gate::forUser($user)->allows('shop.backend.home'))->toBeTrue();

    User::query()->whereKey($user->id)->update(['manager_confirmed_at' => null]);
    expect($user->manager_confirmed_at)->not->toBeNull()
        ->and(Gate::forUser($user)->allows('shop.manager'))->toBeFalse()
        ->and(Gate::forUser($user)->allows('shop.backend.home'))->toBeFalse();
});

it('denies an unverified developer even with a stale verified user model', function () {
    config(['heji.profile' => 'recipe.dev']);
    $user = User::factory()->create(['id' => User::DEVELOPER_ID]);
    expect(Gate::forUser($user)->allows('recipe.admin'))->toBeTrue();
    User::query()->whereKey($user->id)->update(['email_verified_at' => null]);

    expect(Gate::forUser($user)->allows('recipe.admin'))->toBeFalse();
});

it('prevents privilege escalation during public registration', function () {
    config(['heji.profile' => 'shop.dev']);
    $this->post(route('register.store'), [
        'username' => 'site_gate_fixture',
        'email' => 'site-gate-fixture@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'is_site_admin' => true,
    ])->assertRedirect();
    $this->assertAuthenticated();
    $user = User::query()->where('email', 'site-gate-fixture@example.test')->firstOrFail();
    expect($user->is_site_admin)->toBeFalse()
        ->and(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();
});

it('prevents privilege escalation during profile updates', function () {
    config(['heji.profile' => 'stock.dev']);
    $user = User::factory()->create(['id' => User::MANAGER_ID + 1]);

    config(['heji.profile' => null]);
    $this->actingAs($user)->patch(route('profile.update'), [
        'email' => $user->email,
        'is_site_admin' => true,
    ])->assertSessionHasNoErrors()->assertRedirect();

    config(['heji.profile' => 'stock.dev']);
    expect($user->fresh()->is_site_admin)->toBeFalse()
        ->and(Gate::forUser($user)->allows('stock.admin'))->toBeFalse();
});

it('enforces the gate through normal Laravel route middleware', function (string $state, int $status) {
    config(['heji.profile' => 'shop.dev']);
    Route::get('/__site-authorization-fixture', fn () => response()->noContent())
        ->middleware(['web', 'auth', 'verified', 'can:shop.admin']);

    if ($state !== 'guest') {
        $user = User::factory()->create([
            'id' => in_array($state, ['developer', 'unverified'], true)
                ? User::DEVELOPER_ID : User::MANAGER_ID + 1,
        ]);
        if ($state === 'legacy') {
            $user->forceFill(['is_site_admin' => true])->save();
        }
        if ($state === 'unverified') {
            $user->forceFill(['email_verified_at' => null])->save();
        }
        $this->actingAs($user);
    }

    $this->get('/__site-authorization-fixture')->assertStatus($status);
})->with([
    'guest' => ['guest', 302],
    'ordinary user' => ['ordinary', 403],
    'unverified developer' => ['unverified', 302],
    'verified developer' => ['developer', 204],
    'retired administrator flag' => ['legacy', 403],
]);

it('can reverse and reapply the administrator column migration in the test database', function () {
    $migration = require database_path('common/migrations/2026_12_14_000001_add_is_site_admin_to_users_table.php');
    expect(Schema::hasColumn('users', 'is_site_admin'))->toBeTrue();
    $migration->down();
    expect(Schema::hasColumn('users', 'is_site_admin'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumn('users', 'is_site_admin'))->toBeTrue();
    expect(User::factory()->create()->refresh()->is_site_admin)->toBeFalse();
});
