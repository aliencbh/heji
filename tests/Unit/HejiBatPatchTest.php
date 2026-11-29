<?php
// tests/Unit/HejiBatPatchTest.php - 测 创建docker影像.bat 插版本那段的小细节
// 不直接跑 bat, 只检查 bat 文本: 变量 / 分支 / 默认 dev / 生产不误触

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Support\Facades\File;

class HejiBatPatchTest extends TestCase
{
    private function batContent(): string
    {
        // 用 Unicode 码拼文件名, 避免 GBK 乱码
        $name = chr(0x521B); // 这里在 PHP 里用 mb_chr 更准, 下面用 file glob 兜底
        $files = glob(base_path('*.bat'));
        foreach ($files as $f) {
            if (str_contains($f, 'docker') && !str_contains($f, 'clear') && !str_contains($f, 'patch_')) {
                return File::get($f);
            }
        }
        $this->fail('找不到 创建docker影像.bat');
    }

    public function test_bat_has_heji_release_for_dev_and_prod(): void
    {
        $c = $this->batContent();
        $this->assertStringContainsString('heji:release --env=development', $c, 'bat 必须有开发的 heji:release');
        $this->assertStringContainsString('heji:release --env=production', $c, 'bat 必须有生产的 heji:release');
    }

    public function test_bat_empty_defaults_to_dev(): void
    {
        $c = $this->batContent();
        // 小细节: 空输入必须 set ENV=dev, 不能空着就往下走
        $this->assertMatchesRegularExpression('/if\s+"%ENV%"==""\s+set\s+"ENV=dev"/i', $c);
    }

    public function test_bat_prod_branch_exists(): void
    {
        $c = $this->batContent();
        $this->assertStringContainsString(':HEJI_PROD', $c);
        $this->assertStringContainsString(':HEJI_DEV', $c);
        $this->assertStringContainsString(':HEJI_VERSION_DONE', $c);
    }

    public function test_bat_version_show_after_release(): void
    {
        // 小细节: release 后必须 show 一下版本, 方便日志里查
        $c = $this->batContent();
        $this->assertStringContainsString('heji:version --show', $c);
    }

    public function test_bat_no_duplicate_insert(): void
    {
        // 小细节: 补丁不能重复插两次, 否则会跑两次 release
        $c = $this->batContent();
        $this->assertSame(1, substr_count($c, 'heji:release --env=development'), '开发 release 只能出现 1 次');
        $this->assertSame(1, substr_count($c, 'heji:release --env=production'), '生产 release 只能出现 1 次');
    }
}
