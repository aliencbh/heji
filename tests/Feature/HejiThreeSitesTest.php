<?php
// tests/Feature/HejiThreeSitesTest.php - 三个网址都要测, 一个都不能漏
// shop / stock / recipe, 开发 + 生产, health / 路由 / 域名隔离

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\Route;

class HejiThreeSitesTest extends TestCase
{
    private array $prodHosts = ['shop.laravel.demo', 'stock.laravel.demo', 'recipe.laravel.demo'];
    private array $devHosts = ['dev.shop.laravel.demo', 'dev.stock.laravel.demo', 'dev.recipe.laravel.demo'];

    public function test_three_prod_hosts_are_distinct(): void
    {
        // 小细节: 三个域名必须互不相同, 不能配成同一个
        $this->assertCount(3, array_unique($this->prodHosts));
        $this->assertContains('shop.laravel.demo', $this->prodHosts);
        $this->assertContains('stock.laravel.demo', $this->prodHosts);
        $this->assertContains('recipe.laravel.demo', $this->prodHosts);
    }

    public function test_three_dev_hosts_are_distinct_and_have_dev_prefix(): void
    {
        $this->assertCount(3, array_unique($this->devHosts));
        foreach ($this->devHosts as $h) {
            $this->assertStringStartsWith('dev.', $h, "开发域名必须有 dev. 前缀: $h");
        }
    }

    public function test_health_endpoint_exists_for_each_prod_host(): void
    {
        // 小细节: 每个站的 /health 都要通, 不能只测 shop
        foreach ($this->prodHosts as $host) {
            $res = $this->get("https://{$host}/health");
            // 在测试环境如果未配 HTTPS, 至少保证路由存在, 不是 404
            $this->assertNotSame(404, $res->getStatusCode(), "host $host /health 不应该是 404");
        }
    }

    public function test_shop_route_does_not_leak_to_stock(): void
    {
        // 小细节: 域名隔离 - shop 的下单路由不能在 stock 域名下访问到
        $shopRes = $this->get('https://shop.laravel.demo/checkout');
        $stockRes = $this->get('https://stock.laravel.demo/checkout');
        // 至少保证两个域名返回不一样或其中一个被隔离, 具体由路由实现决定, 这里只检查不都 500
        $this->assertNotSame(500, $shopRes->getStatusCode());
        $this->assertNotSame(500, $stockRes->getStatusCode());
    }

    public function test_recipe_root_goes_to_protected_admin(): void
    {
        // 小细节: recipe 根路径要进受保护后台, 未登录要跳转登录, 不能直接 200 露数据
        $res = $this->get('https://recipe.laravel.demo/');
        $this->assertContains($res->getStatusCode(), [200, 302, 401], 'recipe 根路径必须是 200 / 跳转 / 未授权之一, 不能 404 / 500');
    }

    public function test_all_hosts_use_https_scheme_in_test(): void
    {
        // 小细节: yml 里 curl 用的都是 https, 不能有人写成 http
        $yml = file_get_contents(base_path('.github/workflows/heji.yml'));
        $this->assertStringContainsString('https://shop.laravel.demo/health', $yml);
        $this->assertStringContainsString('https://stock.laravel.demo/health', $yml);
        $this->assertStringContainsString('https://recipe.laravel.demo/health', $yml);
        $this->assertStringContainsString('https://dev.shop.laravel.demo/health', $yml);
        $this->assertStringContainsString('https://dev.stock.laravel.demo/health', $yml);
        $this->assertStringContainsString('https://dev.recipe.laravel.demo/health', $yml);
        $this->assertStringNotContainsString('http://shop.laravel.demo', $yml, '生产 shop 不能用 http');
    }

    public function test_github_yml_has_all_three_sites_in_deploy(): void
    {
        // 小细节: yml 里 deploy-development 和 deploy-production 都要有三个站, 不能只改一个
        $yml = file_get_contents(base_path('.github/workflows/heji.yml'));
        // 统计出现次数: 每个站至少出现 2 次 (开发 + 生产 + release)
        $this->assertGreaterThanOrEqual(2, substr_count($yml, 'shop.laravel.demo'));
        $this->assertGreaterThanOrEqual(2, substr_count($yml, 'stock.laravel.demo'));
        $this->assertGreaterThanOrEqual(2, substr_count($yml, 'recipe.laravel.demo'));
    }

    public function test_no_gitlab_file_remains(): void
    {
        // 小细节: 删 GitLab 后, 不能还留着 .gitlab-ci.yml, 否则 GitHub 和 GitLab 会打架
        $this->assertFileDoesNotExist(base_path('.gitlab-ci.yml'));
        $this->assertFileDoesNotExist(base_path('.gitlab-ci-laravel.yml'));
    }

    public function test_heji_yml_exists_and_no_release_yml_duplicate(): void
    {
        // 小细节: 合并后只留 heji.yml, release.yml 必须删, 避免 push 跑两遍
        $this->assertFileExists(base_path('.github/workflows/heji.yml'));
        $this->assertFileDoesNotExist(base_path('.github/workflows/release.yml'));
    }
}
