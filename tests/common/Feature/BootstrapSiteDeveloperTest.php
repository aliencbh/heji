<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('uses verified account ID 1 alone for the developer on every site', function (SiteProfile $profile, string $module, string $other) {
    $this->withoutVite();
    config(['heji.profile' => $profile->value]);
    $legacyDeveloper = User::factory()->create([
        'is_site_admin' => true,
        'backend_role_id' => BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole()->id,
    ]);
    $developer = User::factory()->create(['id' => 1, 'is_site_admin' => false]);
    $host = 'https://'.$module.'.laravel.backend';
    $rolesUrl = $host.'/roles';

    foreach (BackendRole::all() as $role) {
        $role->update(['pages' => []]);
    }

    $this->get($rolesUrl)->assertRedirect($host.'/login');
    $this->actingAs($legacyDeveloper)->get($rolesUrl)->assertForbidden();
    $this->post($rolesUrl, ['name' => '无权限'])->assertForbidden();
    $this->get($host.'/')->assertForbidden();
    $legacyDeveloper->forceFill(['id' => 1]);
    expect(Gate::forUser($legacyDeveloper)->allows($module.'.developer'))->toBeFalse();

    expect($developer->is_site_admin)->toBeFalse()->and($developer->backend_role_id)->toBeNull();
    $this->actingAs($developer)->get($rolesUrl)->assertOk()->assertSee('角色与页面权限');
    $this->get($host.'/')->assertOk();
    $this->get('https://'.$other.'.laravel.backend/roles')->assertNotFound();
    expect(Gate::forUser($developer)->allows($module.'.admin'))->toBeTrue()
        ->and(Gate::forUser($developer)->allows($other.'.developer'))->toBeFalse();

    User::query()->whereKey($developer->id)->update(['email_verified_at' => null]);
    $this->get($rolesUrl)->assertForbidden();
    $this->get($host.'/')->assertForbidden();
    expect(Gate::forUser($developer)->allows($module.'.admin'))->toBeFalse();
})->with([
    'shop' => [SiteProfile::Shop, 'shop', 'stock'],
    'shop dev' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::Stock, 'stock', 'recipe'],
    'stock dev' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::Recipe, 'recipe', 'shop'],
    'recipe dev' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('reserves ID 1 on a fresh sequence and preserves the counter and existing accounts on an upgrade', function () {
    $migration = require database_path('common/migrations/2026_12_27_000008_reserve_developer_user_id.php');
    $migration->down();
    DB::statement('ALTER SEQUENCE users_id_seq RESTART WITH 1');
    $migration->up();
    expect(User::factory()->create()->id)->toBe(2);

    $migration->down();
    $developer = User::factory()->create(['id' => 1]);
    $existing = User::factory()->create();
    $migration->up();
    $migration->up();

    expect(User::factory()->create()->id)->toBe($existing->id + 1);
    $this->assertModelExists($developer);
    $this->assertModelExists($existing);
});

it('rejects legacy grant or revoke commands without modifying accounts', function () {
    $developer = User::factory()->create(['id' => 1]);
    $other = User::factory()->create(['is_site_admin' => true]);

    foreach ([['user' => $other->id], ['user' => 1, '--bootstrap' => true], ['user' => 1, '--revoke' => true]] as $arguments) {
        $this->artisan('heji:developer:grant', $arguments)
            ->expectsOutput('Developer access belongs to verified account #1 on each site.')
            ->assertFailed();
    }

    expect($developer->refresh()->is_site_admin)->toBeFalse()
        ->and($developer->backend_role_id)->toBeNull()
        ->and($other->refresh()->backend_role_id)->toBeNull();
});
