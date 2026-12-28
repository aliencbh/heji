<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();

    $role = BackendRole::query()->create([
        'name' => 'Backend login regression role',
        'pages' => ['home'],
    ]);

    $this->backendUser = User::factory()->create([
        'backend_role_id' => $role->id,
    ]);
});

it('redirects successful login to the selected backend home', function (SiteProfile $profile, string $host) {
    config(['heji.profile' => $profile->value]);
    $user = $this->backendUser;

    $this->post('https://'.$host.'/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect('https://'.$host);

    $this->assertAuthenticatedAs($user);

    $this->get('https://'.$host.'/')
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store');
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop.laravel.backend'],
    'stock' => [SiteProfile::StockDev, 'stock.laravel.backend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe.laravel.backend'],
]);

it('forces a full browser navigation from an Inertia login request', function (SiteProfile $profile, string $host) {
    config(['heji.profile' => $profile->value]);
    $user = $this->backendUser;

    $this->withHeaders([
        'Accept' => 'text/html, application/xhtml+xml',
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
    ])->post('https://'.$host.'/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://'.$host);

    $this->assertAuthenticatedAs($user);

    $this->flushHeaders()->get('https://'.$host.'/')
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store');
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop.laravel.backend'],
    'stock' => [SiteProfile::StockDev, 'stock.laravel.backend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe.laravel.backend'],
]);
