<?php

use App\common\Foundation\SiteProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('redirects successful login to the selected backend home', function (SiteProfile $profile, string $host) {
    config(['heji.profile' => $profile->value]);
    $user = User::factory()->create();
    $user->forceFill(['is_site_admin' => true])->save();

    $this->post('https://'.$host.'/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect('https://'.$host.'/');

    $this->assertAuthenticatedAs($user);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop.laravel.backend'],
    'stock' => [SiteProfile::StockDev, 'stock.laravel.backend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe.laravel.backend'],
]);

it('forces a full browser navigation from an Inertia login request', function (SiteProfile $profile, string $host) {
    config(['heji.profile' => $profile->value]);
    $user = User::factory()->create();
    $user->forceFill(['is_site_admin' => true])->save();

    $this->withHeaders([
        'Accept' => 'text/html, application/xhtml+xml',
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
    ])->post('https://'.$host.'/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://'.$host.'/');

    $this->assertAuthenticatedAs($user);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop.laravel.backend'],
    'stock' => [SiteProfile::StockDev, 'stock.laravel.backend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe.laravel.backend'],
]);
