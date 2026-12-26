<?php

use App\common\Foundation\SiteProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
});

it('renders the shop frontend home on the shop hosts', function () {
    $this->get('https://shop.laravel.frontend/')
        ->assertOk()
        ->assertViewIs('shop::frontend.home')
        ->assertSee('店铺商城')
        ->assertDontSee('店铺后台');
});

it('rejects the shop frontend host for another site profile', function () {
    config(['heji.profile' => SiteProfile::StockDev->value]);

    $this->get('https://shop.laravel.frontend/')->assertNotFound();
});

it('rejects the shop frontend host without a selected site profile', function () {
    config(['heji.profile' => null]);

    $this->get('https://shop.laravel.frontend/')->assertNotFound();
});
