<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\Models\User;

it('marks each authenticated backend home response as private and uncacheable', function (SiteProfile $profile, string $module) {
    $this->withoutVite();
    config(['heji.profile' => $profile->value]);

    $base = 'https://'.$module.'.laravel.backend';
    $url = route($module.'.backend.home');

    expect(parse_url($url, PHP_URL_HOST))->toBe($module.'.laravel.backend')
        ->and((parse_url($url, PHP_URL_PATH) ?? '/'))->toBe('/');

    $this->get($base.'/')->assertRedirect($base.'/login');

    $this->actingAs(User::factory()->create())
        ->get($base.'/')->assertForbidden();

    $role = BackendRole::query()->create([
        'name' => 'Backend home regression role',
        'pages' => ['home'],
    ]);
    $member = User::factory()->create(['backend_role_id' => $role->id]);

    $this->actingAs($member)
        ->get($base.'/')
        ->assertOk()
        ->assertViewIs($module.'::backend.home')
        ->assertHeaderContains('Cache-Control', 'private')
        ->assertHeaderContains('Cache-Control', 'no-store');
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);
