<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\Models\User;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
});

function serverStatusDeveloper(): User
{
    return User::factory()->create([
        'is_site_admin' => true,
        'backend_role_id' => BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole()->id,
    ]);
}

it('protects the server status page and network endpoint on every backend', function (SiteProfile $profile, string $module, string $other) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/server-status';
    $this->get($url)->assertRedirect('https://'.$module.'.laravel.backend/login');
    $administrator = User::factory()->create(['is_site_admin' => true]);
    $this->actingAs($administrator)->get($url)->assertForbidden();
    $this->get($url.'/network-test?bytes=16384')->assertForbidden();
    $this->get('https://'.$other.'.laravel.backend/server-status')->assertNotFound();

    $this->actingAs(serverStatusDeveloper())->get($url)->assertOk()
        ->assertSee('服务器状态')->assertSee('服务器到当前设备的网络测速')->assertSee('aria-current="page"', false);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('returns a bounded no-store payload for the server download speed test', function () {
    $this->actingAs(serverStatusDeveloper());
    $response = $this->get('https://shop.laravel.backend/server-status/network-test?bytes=16384');

    $response->assertOk()
        ->assertHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
        ->assertHeaderContains('Content-Type', 'application/octet-stream')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(strlen($response->getContent()))->toBe(16384);
});

it('rejects network payloads outside the safe range', function () {
    $this->actingAs(serverStatusDeveloper());

    $this->get('https://shop.laravel.backend/server-status/network-test?bytes=1024')
        ->assertSessionHasErrors('bytes');
    $this->get('https://shop.laravel.backend/server-status/network-test?bytes=1048577')
        ->assertSessionHasErrors('bytes');
});
