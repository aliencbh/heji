<?php

use App\common\Foundation\SiteProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
});

it('lets verified shop developers and confirmed managers sign in and return to the backend home', function (SiteProfile $profile, bool $manager) {
    config(['heji.profile' => $profile->value]);
    $user = User::factory()->create($manager
        ? ['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]
        : ['id' => User::DEVELOPER_ID]);

    $this->get('https://shop.laravel.backend/')
        ->assertRedirect('https://shop.laravel.backend/login')
        ->assertSessionHas('url.intended', 'https://shop.laravel.backend');

    $this->post('https://shop.laravel.backend/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect('https://shop.laravel.backend');
    $this->assertAuthenticatedAs($user);

    $this->get('https://shop.laravel.backend/')
        ->assertOk()
        ->assertViewIs('shop::backend.home')
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('店铺后台')
        ->assertSee($user->username)
        ->assertSee('name="_token"', false);

    $this->post('https://shop.laravel.backend/logout')->assertRedirect('https://shop.laravel.backend');
    $this->assertGuest();
})->with([
    'production developer' => [SiteProfile::Shop, false],
    'development developer' => [SiteProfile::ShopDev, false],
    'production manager' => [SiteProfile::Shop, true],
    'development manager' => [SiteProfile::ShopDev, true],
]);

it('forbids ordinary users from the shop backend even with a retired administrator flag', function (bool $legacy) {
    $user = User::factory()->create(['id' => User::MANAGER_ID + 1]);
    $user->forceFill(['is_site_admin' => $legacy])->save();

    $this->actingAs($user)
        ->get('https://shop.laravel.backend/')
        ->assertForbidden();
})->with([
    'ordinary' => [false],
    'retired administrator flag' => [true],
]);

it('requires email verification before a developer can enter the shop backend', function () {
    $user = User::factory()->unverified()->create(['id' => User::DEVELOPER_ID]);

    $this->actingAs($user)
        ->get('https://shop.laravel.backend/')
        ->assertRedirect('https://shop.laravel.backend/email/verify');
});

it('returns not found on the backend host outside the shop profiles', function (?string $profile) {
    config(['heji.profile' => $profile]);

    $this->get('https://shop.laravel.backend/')->assertNotFound();
    $this->assertGuest();
})->with([
    'native' => [null],
    'stock production' => [SiteProfile::Stock->value],
    'stock development' => [SiteProfile::StockDev->value],
    'recipe production' => [SiteProfile::Recipe->value],
    'recipe development' => [SiteProfile::RecipeDev->value],
]);

it('keeps the shop frontend host separate from the backend home', function () {
    $user = User::factory()->create(['id' => User::DEVELOPER_ID]);

    $this->actingAs($user)
        ->get('https://shop.laravel.frontend/')
        ->assertOk()
        ->assertDontSee('店铺后台');
});
