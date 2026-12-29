<?php

use App\common\Foundation\SiteProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::RecipeDev->value]);
});

it('lets verified recipe developers and confirmed managers sign in and return to the backend home', function (SiteProfile $profile, bool $manager) {
    config(['heji.profile' => $profile->value]);
    $user = User::factory()->create($manager
        ? ['id' => User::MANAGER_ID, 'manager_confirmed_at' => now()]
        : ['id' => User::DEVELOPER_ID]);

    $this->get('https://recipe.laravel.backend/')
        ->assertRedirect('https://recipe.laravel.backend/login')
        ->assertSessionHas('url.intended', 'https://recipe.laravel.backend');

    $this->post('https://recipe.laravel.backend/login', [
        'username' => $user->username,
        'password' => 'password',
    ])->assertRedirect('https://recipe.laravel.backend');

    $this->get('https://recipe.laravel.backend/')
        ->assertOk()
        ->assertViewIs('recipe::backend.home')
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('食谱后台')
        ->assertSee($user->username)
        ->assertSee('name="_token"', false);
})->with([
    'production developer' => [SiteProfile::Recipe, false],
    'development developer' => [SiteProfile::RecipeDev, false],
    'production manager' => [SiteProfile::Recipe, true],
    'development manager' => [SiteProfile::RecipeDev, true],
]);

it('forbids ordinary users from the recipe backend even with a retired administrator flag', function (bool $legacy) {
    $user = User::factory()->create(['id' => User::MANAGER_ID + 1]);
    $user->forceFill(['is_site_admin' => $legacy])->save();

    $this->actingAs($user)
        ->get('https://recipe.laravel.backend/')
        ->assertForbidden();
})->with([
    'ordinary' => [false],
    'retired administrator flag' => [true],
]);

it('returns not found on the backend host outside recipe profiles', function (?string $profile) {
    config(['heji.profile' => $profile]);

    $this->get('https://recipe.laravel.backend/')->assertNotFound();
    $this->assertGuest();
})->with([
    'native' => [null],
    'shop production' => [SiteProfile::Shop->value],
    'shop development' => [SiteProfile::ShopDev->value],
    'stock production' => [SiteProfile::Stock->value],
    'stock development' => [SiteProfile::StockDev->value],
]);

it('requires email verification before a developer can enter the recipe backend', function () {
    $user = User::factory()->unverified()->create(['id' => User::DEVELOPER_ID]);

    $this->actingAs($user)
        ->get('https://recipe.laravel.backend/')
        ->assertRedirect('https://recipe.laravel.backend/email/verify');
});
