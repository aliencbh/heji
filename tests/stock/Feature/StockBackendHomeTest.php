<?php

use App\common\Foundation\SiteProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::StockDev->value]);
});

it('lets verified stock developers and confirmed managers sign in and return to the backend home', function (SiteProfile $profile, bool $manager) {
    config(['heji.profile' => $profile->value]);
    $user = User::factory()->create($manager
        ? ['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]
        : ['id' => User::DEVELOPER_ID]);

    $this->get('https://stock.laravel.backend/')
        ->assertRedirect('https://stock.laravel.backend/login')
        ->assertSessionHas('url.intended', 'https://stock.laravel.backend');

    $this->post('https://stock.laravel.backend/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect('https://stock.laravel.backend');

    $this->get('https://stock.laravel.backend/')
        ->assertOk()
        ->assertViewIs('stock::backend.home')
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('库存后台')
        ->assertSee($user->username)
        ->assertSee('name="_token"', false);
})->with([
    'production developer' => [SiteProfile::Stock, false],
    'development developer' => [SiteProfile::StockDev, false],
    'production manager' => [SiteProfile::Stock, true],
    'development manager' => [SiteProfile::StockDev, true],
]);

it('forbids ordinary users from the stock backend even with a retired administrator flag', function (bool $legacy) {
    $user = User::factory()->create(['id' => User::MANAGER_ID + 1]);
    $user->forceFill(['is_site_admin' => $legacy])->save();

    $this->actingAs($user)
        ->get('https://stock.laravel.backend/')
        ->assertForbidden();
})->with([
    'ordinary' => [false],
    'retired administrator flag' => [true],
]);

it('returns not found on the backend host outside stock profiles', function (?string $profile) {
    config(['heji.profile' => $profile]);

    $this->get('https://stock.laravel.backend/')->assertNotFound();
    $this->assertGuest();
})->with([
    'native' => [null],
    'shop production' => [SiteProfile::Shop->value],
    'shop development' => [SiteProfile::ShopDev->value],
    'recipe production' => [SiteProfile::Recipe->value],
    'recipe development' => [SiteProfile::RecipeDev->value],
]);

it('requires email verification before a developer can enter the stock backend', function () {
    $user = User::factory()->unverified()->create(['id' => User::DEVELOPER_ID]);

    $this->actingAs($user)
        ->get('https://stock.laravel.backend/')
        ->assertRedirect('https://stock.laravel.backend/email/verify');
});
