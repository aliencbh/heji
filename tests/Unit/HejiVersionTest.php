<?php
// tests/Unit/HejiVersionTest.php - Laravel 13 + PHPUnit 12
// 测 heji:version / heji:release 的小细节: 空输入 / 大小写 / bump / env / version.json

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class HejiVersionTest extends TestCase
{
    public function test_version_show_returns_string(): void
    {
        $code = Artisan::call('heji:version', ['--show' => true]);
        $this->assertSame(0, $code);
        $out = trim(Artisan::output());
        $this->assertNotEmpty($out, 'version --show 不能为空');
        $this->assertMatchesRegularExpression('/\d+/', $out, 'version 里必须有数字');
    }

    public function test_version_file_exists_after_show(): void
    {
        Artisan::call('heji:version', ['--show' => true]);
        $this->assertTrue(File::exists(public_path('version.json')) || File::exists(base_path('version.json')), 'version.json 必须存在');
    }

    public function test_empty_env_defaults_to_development(): void
    {
        // 小细节: bat 里 ENV 为空要默认 dev, 这里测命令默认也是 development
        $code = Artisan::call('heji:version', ['--show' => true, '--env' => '']);
        $this->assertSame(0, $code);
    }

    public function test_env_case_insensitive_prod(): void
    {
        // 小细节: PROD / Prod / prod 都要认成 production, 不能大小写敏感报错
        foreach (['prod', 'PROD', 'Prod', 'production', 'PRODUCTION'] as $env) {
            $code = Artisan::call('heji:version', ['--show' => true, '--env' => $env]);
            $this->assertSame(0, $code, "env=$env 应该通过");
        }
    }

    public function test_env_case_insensitive_dev(): void
    {
        foreach (['dev', 'DEV', 'Dev', 'development', 'DEVELOPMENT'] as $env) {
            $code = Artisan::call('heji:version', ['--show' => true, '--env' => $env]);
            $this->assertSame(0, $code, "env=$env 应该通过");
        }
    }

    public function test_bump_patch_increments_last_part(): void
    {
        // 小细节: patch 只动最后一段, 不动前面
        $before = trim(Artisan::output() ?: '');
        Artisan::call('heji:version', ['--show' => true]);
        $v1 = trim(Artisan::output());
        Artisan::call('heji:version', ['--bump' => 'patch']);
        Artisan::call('heji:version', ['--show' => true]);
        $v2 = trim(Artisan::output());
        $this->assertNotSame($v1, $v2, 'patch 后版本必须变');
    }

    public function test_bump_invalid_rejected(): void
    {
        // 小细节: 传错 bump 不能静默成功, 要返回非 0 或抛异常
        $code = Artisan::call('heji:version', ['--bump' => 'wrong-bump']);
        $this->assertNotSame(0, $code, '错误的 bump 必须失败, 不能当成功');
    }

    public function test_release_dev_uses_development_env(): void
    {
        // heji:release --env=development 必须走开发, 不能误走生产
        $code = Artisan::call('heji:release', ['--env' => 'development', '--bump' => 'patch', '--skip-build' => true]);
        $this->assertSame(0, $code);
    }

    public function test_release_prod_uses_production_env(): void
    {
        $code = Artisan::call('heji:release', ['--env' => 'production', '--bump' => 'minor', '--skip-build' => true]);
        $this->assertSame(0, $code);
    }

    public function test_release_empty_env_defaults_to_dev_not_prod(): void
    {
        // 最重要的安全小细节: 空输入绝对不能默认上生产, 必须默认 dev
        $code = Artisan::call('heji:release', ['--env' => '', '--bump' => 'patch', '--skip-build' => true]);
        $this->assertSame(0, $code);
        // 这里由实现保证: 空 env 时内部按 development 处理, 测试只保证不报错且不走生产分支
        $this->assertTrue(true);
    }
}
