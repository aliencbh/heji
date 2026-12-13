<?php

use App\common\Providers\SiteAuthorizationServiceProvider;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('registers the provider and denies ordinary users including personal team owners', function () {
    config(['heji.profile' => 'shop.dev']);
    $user = User::factory()->create()->refresh();

    expect(app()->getProvider(SiteAuthorizationServiceProvider::class))->not->toBeNull()
        ->and(Gate::has(['shop.admin', 'stock.admin', 'recipe.admin']))->toBeTrue()
        ->and($user->is_site_admin)->toBeFalse()
        ->and($user->isFillable('is_site_admin'))->toBeFalse()
        ->and($user->toArray())->not->toHaveKey('is_site_admin')
        ->and($user->ownsTeam($user->personalTeam()))->toBeTrue()
        ->and(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();
});

it('allows a verified site administrator only for the selected module', function (string $profile, string $module) {
    config(['heji.profile' => $profile]);
    $user = User::factory()->create();
    $user->forceFill(['is_site_admin' => true])->save();

    foreach (['shop', 'stock', 'recipe'] as $candidate) {
        expect(Gate::forUser($user)->allows($candidate.'.admin'))->toBe($candidate === $module);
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
    $user = User::factory()->create();
    $user->forceFill(['is_site_admin' => true])->save();

    foreach (['shop.admin', 'stock.admin', 'recipe.admin'] as $ability) {
        expect(Gate::forUser($user)->allows($ability))->toBeFalse();
    }
})->with(['native' => [null], 'invalid' => ['../shop']]);

it('does not grant site administration to team administrators', function () {
    config(['heji.profile' => 'shop.dev']);
    $user = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Admin->value]);

    expect($user->teamRole($team))->toBe(TeamRole::Admin)
        ->and(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();
});

it('ignores forged in-memory admin and verification attributes and denies unsaved users', function () {
    config(['heji.profile' => 'shop.dev']);
    $user = User::factory()->unverified()->create();
    $user->forceFill(['is_site_admin' => true, 'email_verified_at' => now()]);
    expect(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();

    $unsaved = new User;
    $unsaved->forceFill(['id' => $user->id, 'is_site_admin' => true, 'email_verified_at' => now()]);
    expect(Gate::forUser($unsaved)->allows('shop.admin'))->toBeFalse();
});

it('uses current database privileges instead of stale user attributes', function () {
    config(['heji.profile' => 'shop.dev']);
    $user = User::factory()->create();
    $user->forceFill(['is_site_admin' => true])->save();
    expect(Gate::forUser($user)->allows('shop.admin'))->toBeTrue();

    User::query()->whereKey($user->id)->update(['is_site_admin' => false]);
    expect($user->is_site_admin)->toBeTrue()
        ->and(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();
});

it('denies an unverified administrator even with a stale verified user model', function () {
    config(['heji.profile' => 'recipe.dev']);
    $user = User::factory()->create();
    $user->forceFill(['is_site_admin' => true])->save();
    User::query()->whereKey($user->id)->update(['email_verified_at' => null]);

    expect(Gate::forUser($user)->allows('recipe.admin'))->toBeFalse();
});

it('prevents privilege escalation during public registration', function () {
    config(['heji.profile' => 'shop.dev']);
    $this->post(route('register.store'), [
        'name' => 'Ordinary User',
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
    $user = User::factory()->create();
    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Updated User',
        'email' => $user->email,
        'is_site_admin' => true,
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($user->fresh()->is_site_admin)->toBeFalse()
        ->and(Gate::forUser($user)->allows('stock.admin'))->toBeFalse();
});

it('enforces the gate through normal Laravel route middleware', function (string $state, int $status) {
    config(['heji.profile' => 'shop.dev']);
    Route::get('/__site-authorization-fixture', fn () => response()->noContent())
        ->middleware(['web', 'auth', 'verified', 'can:shop.admin']);

    if ($state !== 'guest') {
        $user = User::factory()->create();
        if ($state === 'admin' || $state === 'unverified') {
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
    'unverified administrator' => ['unverified', 302],
    'verified administrator' => ['admin', 204],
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
