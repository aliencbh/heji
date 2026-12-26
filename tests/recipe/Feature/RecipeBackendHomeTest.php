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

it('lets verified recipe administrators sign in and return to the backend home', function (SiteProfile $profile) {
    config(['heji.profile' => $profile->value]);
    $user = User::factory()->create(['name' => '食谱管理员 <Ops>']);
    $user->forceFill(['is_site_admin' => true])->save();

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
        ->assertSee($user->name)
        ->assertSee('name="_token"', false);
})->with([
    'production' => [SiteProfile::Recipe],
    'development' => [SiteProfile::RecipeDev],
]);

it('forbids ordinary users from the recipe backend', function () {
    $this->actingAs(User::factory()->create())
        ->get('https://recipe.laravel.backend/')
        ->assertForbidden();
});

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
