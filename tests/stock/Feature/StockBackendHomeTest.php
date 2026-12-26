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

it('lets verified stock administrators sign in and return to the backend home', function (SiteProfile $profile) {
    config(['heji.profile' => $profile->value]);
    $user = User::factory()->create(['name' => '库存管理员 <Ops>']);
    $user->forceFill(['is_site_admin' => true])->save();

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
        ->assertSee($user->name)
        ->assertSee('name="_token"', false);
})->with([
    'production' => [SiteProfile::Stock],
    'development' => [SiteProfile::StockDev],
]);

it('forbids ordinary users from the stock backend', function () {
    $this->actingAs(User::factory()->create())
        ->get('https://stock.laravel.backend/')
        ->assertForbidden();
});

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
