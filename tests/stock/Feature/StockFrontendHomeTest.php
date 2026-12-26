<?php

use App\common\Foundation\SiteProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::StockDev->value]);
});

it('renders the stock frontend home on the stock hosts', function () {
    $this->get('https://stock.laravel.frontend/')
        ->assertOk()
        ->assertViewIs('stock::frontend.home')
        ->assertSee('库存采购')
        ->assertDontSee('库存后台');
});

it('rejects the stock frontend host for another site profile', function () {
    config(['heji.profile' => SiteProfile::ShopDev->value]);

    $this->get('https://stock.laravel.frontend/')->assertNotFound();
});

it('rejects the stock frontend host without a selected site profile', function () {
    config(['heji.profile' => null]);

    $this->get('https://stock.laravel.frontend/')->assertNotFound();
});
