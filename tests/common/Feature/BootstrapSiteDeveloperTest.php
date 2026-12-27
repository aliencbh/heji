<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->bootstrapPrompt = 'Grant administrator and developer access to account #1 in shop.dev?';
});

it('promotes account ID 1 even if another account was created first and all page permissions are empty', function () {
    $other = User::factory()->create(['id' => 2, 'is_site_admin' => true]);
    $target = User::factory()->create(['id' => 1]);
    $developer = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
    foreach (BackendRole::all() as $role) {
        $role->update(['pages' => []]);
    }

    $rolesUrl = 'https://shop.laravel.backend/roles';
    $this->actingAs($target)->get($rolesUrl)->assertForbidden();
    $this->actingAs($other)->get($rolesUrl)->assertForbidden();

    $this->mock(CreateSiteAdministrator::class)->shouldReceive('assertTarget')->twice()->andReturn(SiteProfile::ShopDev);
    $arguments = ['user' => 1, '--bootstrap' => true];
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->artisan('heji:developer:grant', $arguments)
            ->expectsConfirmation($this->bootstrapPrompt, 'yes')
            ->expectsOutput('Developer access granted.')
            ->assertSuccessful();
    }

    $target->refresh();
    expect($target->is_site_admin)->toBeTrue()
        ->and($target->backend_role_id)->toBe($developer->id)
        ->and($other->fresh()->backend_role_id)->toBeNull();
    $this->actingAs($target)->get($rolesUrl)->assertOk()->assertSee('角色与页面权限');
    $this->actingAs($other)->get($rolesUrl)->assertForbidden();
    $this->post($rolesUrl, ['name' => '无权限'])->assertForbidden();
});

it('requires an interactive, explicitly selected site and confirmation', function () {
    $target = User::factory()->create(['id' => 1]);
    $arguments = ['user' => 1, '--bootstrap' => true];

    $this->artisan('heji:developer:grant', $arguments + ['--no-interaction' => true])->assertFailed();
    $this->artisan('heji:developer:grant', $arguments)
        ->expectsOutput('Developer access change failed. Check the selected site, database migrations and account.')
        ->assertFailed();

    $this->mock(CreateSiteAdministrator::class)->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $this->artisan('heji:developer:grant', $arguments)
        ->expectsConfirmation($this->bootstrapPrompt, 'no')
        ->assertFailed();

    expect($target->fresh()->is_site_admin)->toBeFalse()
        ->and($target->fresh()->backend_role_id)->toBeNull();
});

it('rejects a different ID or a bootstrap revoke', function (int $id, bool $revoke) {
    $this->mock(CreateSiteAdministrator::class)->shouldNotReceive('assertTarget');
    $this->artisan('heji:developer:grant', ['user' => $id, '--bootstrap' => true, '--revoke' => $revoke])
        ->expectsOutput('Use --bootstrap only to grant access to account #1.')
        ->assertFailed();
})->with([
    'different ID' => [2, false],
    'revoke' => [1, true],
]);

it('requires account ID 1 to exist and have a verified email', function (bool $createTarget) {
    $other = User::factory()->create(['id' => 2]);
    $target = $createTarget ? User::factory()->unverified()->create(['id' => 1]) : null;

    $this->mock(CreateSiteAdministrator::class)->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $this->artisan('heji:developer:grant', ['user' => 1, '--bootstrap' => true])
        ->expectsConfirmation($this->bootstrapPrompt, 'yes')
        ->expectsOutput('Account #1 must exist and have a verified email address.')
        ->assertFailed();

    expect($other->fresh()->is_site_admin)->toBeFalse()
        ->and($other->fresh()->backend_role_id)->toBeNull();
    if ($target !== null) {
        expect($target->fresh()->is_site_admin)->toBeFalse()
            ->and($target->fresh()->backend_role_id)->toBeNull();
    }
})->with([
    'missing' => [false],
    'unverified' => [true],
]);
