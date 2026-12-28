<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('renders the shared navigation and current page on each backend host', function (SiteProfile $profile, string $host, string $siteName) {
    config(['heji.profile' => $profile->value]);
    $this->withoutVite();
    $user = User::factory()->create(['id' => User::DEVELOPER_ID]);

    $response = $this->actingAs($user)->get('https://'.$host.'/');
    $response->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
    $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
    $menu = $html->querySelector('nav[aria-label="后台导航"]');
    $breadcrumb = $html->querySelector('nav[aria-label="面包屑导航"] ol');
    expect($html->querySelector('#backend-shell[data-theme="black"][data-sidebar-collapsed="true"]'))->not->toBeNull()
        ->and($html->querySelector('#backend-sidebar-toggle[aria-controls="backend-sidebar"]'))->not->toBeNull()
        ->and($html->querySelector('#backend-sidebar-open[aria-controls="backend-sidebar"]'))->not->toBeNull()
        ->and($html->querySelector('#backend-layout-action[aria-expanded="false"][aria-label="选择颜色"]'))->not->toBeNull()
        ->and($html->querySelector('#backend-theme-palette[hidden]'))->not->toBeNull()
        ->and($html->querySelector('#backend-translation-action[aria-label="切换英文"] svg circle'))->not->toBeNull()
        ->and($menu?->querySelector('[data-sidebar-group="workspace"] .backend-nav-group-icon'))->not->toBeNull()
        ->and($menu?->querySelector('[data-sidebar-group="developer"] .backend-nav-group-icon'))->not->toBeNull()
        ->and(trim($html->querySelector('#backend-layout-action [data-i18n-zh="切换布局"]')?->textContent ?? ''))->toBe('切换布局')
        ->and($menu?->querySelector('a[aria-current="page"]')?->getAttribute('href'))->toBe('/')
        ->and($menu?->querySelector('a[href="/#backend-account"]'))->toBeNull()
        ->and(trim($breadcrumb?->querySelector('li span')?->textContent ?? ''))->toBe($siteName)
        ->and(trim($breadcrumb?->querySelector('[aria-current="page"]')?->textContent ?? ''))->toBe('后台首页')
        ->and($html->querySelector('a[href="#backend-content"]'))->not->toBeNull()
        ->and($html->querySelector('main#backend-content h1')?->textContent)->toBe('后台首页')
        ->and(trim($html->querySelector('#backend-account .backend-account-details strong')?->textContent ?? ''))->toBe($user->username)
        ->and($html->querySelector('#backend-account form[method="POST"][action="/logout"] input[name="_token"]'))->not->toBeNull();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop.laravel.backend', '店铺后台'],
    'stock' => [SiteProfile::StockDev, 'stock.laravel.backend', '库存后台'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe.laravel.backend', '食谱后台'],
]);

it('shows only authorized navigation to ordinary members even with a retired administrator flag', function (SiteProfile $profile, string $host) {
    config(['heji.profile' => $profile->value]);
    $this->withoutVite();

    $role = BackendRole::query()->create([
        'name' => 'Navigation regression member',
        'pages' => ['home'],
    ]);
    $user = User::factory()->create(['backend_role_id' => $role->id]);
    $base = 'https://'.$host;
    $this->actingAs($user);

    $restrictedPaths = [
        '/categories',
        '/roles',
        '/database-audit',
        '/error-logs',
        '/test-logs',
        '/database-backups',
        '/server-status',
    ];

    foreach ([false, true] as $legacyFlag) {
        $user->forceFill(['is_site_admin' => $legacyFlag])->save();

        $response = $this->get($base.'/')
            ->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store');
        $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
        $menu = $html->querySelector('nav[aria-label="后台导航"]');

        expect($menu)->not->toBeNull()
            ->and($menu?->querySelector('a[aria-current="page"]')?->getAttribute('href'))->toBe('/')
            ->and($menu?->querySelector('[data-sidebar-group="workspace"]'))->not->toBeNull()
            ->and($menu?->querySelector('[data-sidebar-group="developer"]'))->toBeNull()
            ->and($html->querySelector('#backend-nav-developer'))->toBeNull()
            ->and($html->querySelector('#backend-account form[method="POST"][action="/logout"] input[name="_token"]'))->not->toBeNull();

        foreach ($restrictedPaths as $path) {
            expect($menu?->querySelector('a[href="'.$path.'"]'))->toBeNull();
            $this->get($base.$path)->assertForbidden();
        }
    }
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop.laravel.backend'],
    'stock' => [SiteProfile::StockDev, 'stock.laravel.backend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe.laravel.backend'],
]);
