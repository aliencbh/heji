<?php
// tests/Feature/HejiAllBackendsAuthTest.php - v2
// 规则: 所有后台未登录都要跳转, 不止 recipe 一个
// 根路径规则也要测三个站, 不能只测 recipe 一个

namespace Tests\Feature;

use Tests\TestCase;

class HejiAllBackendsAuthTest extends TestCase
{
    private array $backendPaths = [
        '/admin',
        '/admin/shop',
        '/admin/products',
        '/admin/orders',
        '/admin/stock',
        '/admin/items',
        '/admin/purchase',
        '/admin/inventory',
        '/admin/recipe',
        '/admin/recipes',
        '/admin/ingredients',
        '/admin/calendar',
        '/admin/dashboard',
        '/admin/users',
        '/admin/roles',
        '/admin/audit',
        '/admin/logs',
        '/admin/backups',
        '/admin/server',
        '/developer',
        '/admin/developer',
    ];

    private array $hosts = [
        'shop.laravel.demo',
        'stock.laravel.demo',
        'recipe.laravel.demo',
    ];

    // 三个站根路径的预期: recipe 根路径就是后台, 必须跳转; shop / stock 根路径如果是公开前台可以 200, 如果是受保护也必须跳转
    // 但不管哪种, 都不能 500, 302 不能跳回自己 / 首页循环, 必须跳 login
    public function test_all_three_roots_when_guest(): void
    {
        foreach ($this->hosts as $host) {
            $res = $this->get("https://{$host}/");
            $code = $res->getStatusCode();
            $loc = strtolower($res->headers->get('Location') ?? '');

            // 小细节 1: 根路径不能 500, 不能 404
            $this->assertNotSame(500, $code, "host=$host / 不能 500");
            $this->assertNotSame(404, $code, "host=$host / 不能 404");

            // 小细节 2: 如果是 302, 必须跳到 login, 不能跳回后台自己 / 首页循环
            if ($code === 302) {
                $this->assertStringContainsString('login', $loc, "host=$host / 302 必须跳到 login, 实际跳到 $loc");
                $this->assertStringNotContainsString('/admin', $loc, "host=$host / 302 不能跳回 /admin 自己");
                $this->assertStringNotContainsString('developer', $loc, "host=$host / 302 不能跳回 /developer 自己");
                // 不能跳回首页自己: Location 不能就是 / 或 https://host/ 本身
                $this->assertNotSame("https://{$host}/", $loc, "host=$host / 302 不能跳回首页自己, 会循环");
                $this->assertNotSame('/', $loc, "host=$host / 302 不能跳回 / 自己");
            }

            // 小细节 3: 如果是 200, 必须是公开前台, 不能露后台数据
            if ($code === 200) {
                $body = strtolower($res->getContent() ?: '');
                $this->assertStringNotContainsString('app_key', $body, "host=$host / 200 不能露 APP_KEY");
                $this->assertStringNotContainsString('password', $body, "host=$host / 200 不能露 password");
            }
        }
    }

    public function test_recipe_root_redirects_when_guest(): void
    {
        // recipe 根路径就是后台, 未登录必须是 302 / 401, 不能 200
        $res = $this->get('https://recipe.laravel.demo/');
        $this->assertContains($res->getStatusCode(), [302, 401], 'recipe / 未登录必须是 302 / 401, 不能 200');
        if ($res->getStatusCode() === 302) {
            $loc = strtolower($res->headers->get('Location') ?? '');
            $this->assertStringContainsString('login', $loc);
            $this->assertStringNotContainsString('/admin', $loc);
            $this->assertNotSame('https://recipe.laravel.demo/', $loc);
        }
    }

    public function test_shop_root_when_guest(): void
    {
        // shop 根路径: 公开商品前台可以 200, 但如果配置成受保护, 也必须 302 跳 login, 不能循环
        $res = $this->get('https://shop.laravel.demo/');
        $code = $res->getStatusCode();
        $this->assertContains($code, [200, 302, 401], "shop / 必须是 200 公开 / 302 跳 login / 401, 不能是 $code");
        if ($code === 302) {
            $loc = strtolower($res->headers->get('Location') ?? '');
            $this->assertStringContainsString('login', $loc, "shop / 302 必须跳 login, 实际 $loc");
            $this->assertNotSame('https://shop.laravel.demo/', $loc, 'shop / 302 不能跳回自己');
        }
    }

    public function test_stock_root_when_guest(): void
    {
        // stock 根路径: 经授权员工才能提交采购, 未登录大概率要跳转, 同样不能循环
        $res = $this->get('https://stock.laravel.demo/');
        $code = $res->getStatusCode();
        $this->assertContains($code, [200, 302, 401], "stock / 必须是 200 / 302 / 401, 不能是 $code");
        if ($code === 302) {
            $loc = strtolower($res->headers->get('Location') ?? '');
            $this->assertStringContainsString('login', $loc, "stock / 302 必须跳 login, 实际 $loc");
            $this->assertNotSame('https://stock.laravel.demo/', $loc, 'stock / 302 不能跳回自己');
        }
    }

    public function test_all_backends_redirect_when_guest_on_all_hosts(): void
    {
        foreach ($this->hosts as $host) {
            foreach ($this->backendPaths as $path) {
                $res = $this->get("https://{$host}{$path}");
                $code = $res->getStatusCode();
                $this->assertContains($code, [302, 401, 403, 404], "host=$host path=$path 未登录必须是 302/401/403/404, 不能是 $code");
                $this->assertNotSame(200, $code, "host=$host path=$path 未登录不能 200");
                $this->assertNotSame(500, $code, "host=$host path=$path 不能 500");
                if ($code === 302) {
                    $loc = strtolower($res->headers->get('Location') ?? '');
                    $this->assertStringContainsString('login', $loc, "host=$host path=$path 302 必须跳 login, 实际 $loc");
                }
            }
        }
    }

    public function test_all_backends_do_not_leak_sensitive_keys_when_guest(): void
    {
        foreach ($this->hosts as $host) {
            foreach (['/admin', '/developer', '/admin/backups', '/admin/logs'] as $path) {
                $res = $this->get("https://{$host}{$path}");
                $body = strtolower($res->getContent() ?: '');
                $this->assertStringNotContainsString('app_key', $body);
                $this->assertStringNotContainsString('password', $body);
                $this->assertStringNotContainsString('secret', $body);
            }
        }
    }

    public function test_guest_cannot_access_api_backend_when_guest(): void
    {
        foreach ($this->hosts as $host) {
            foreach (['/api/admin/users', '/api/admin/orders', '/api/admin/backups'] as $path) {
                $res = $this->get("https://{$host}{$path}");
                $this->assertNotSame(200, $res->getStatusCode());
                $this->assertContains($res->getStatusCode(), [302, 401, 403, 404]);
            }
        }
    }

    public function test_login_page_itself_is_accessible(): void
    {
        foreach ($this->hosts as $host) {
            $res = $this->get("https://{$host}/login");
            $this->assertContains($res->getStatusCode(), [200, 302]);
            $this->assertNotSame(500, $res->getStatusCode());
        }
    }
}
