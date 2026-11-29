<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class HejiBatPatchTest extends TestCase
{
    private function batContent(): string
    {
        // 通过脚本内容检查批处理分支，不在测试机上启动 Docker 或发布流程。
        $files = glob(dirname(__DIR__, 2).'/*.bat');

        foreach ($files as $file) {
            if (str_contains($file, 'docker') && !str_contains($file, 'clear') && !str_contains($file, 'patch_')) {
                return str_replace("\r\n", "\n", file_get_contents($file));
            }
        }

        self::fail('找不到 Docker 启动批处理文件');
    }

    public function test_batch_file_delegates_release_to_isolated_operations_script(): void
    {
        // 唯一发布入口必须是运维容器的 release 流程。
        $content = $this->batContent();

        self::assertSame(1, substr_count($content, 'ops release'));
        self::assertStringContainsString('docker compose', $content);
    }

    public function test_empty_environment_input_keeps_development_as_default(): void
    {
        // 回车不输入时应保留前面设置的 dev 默认值。
        self::assertMatchesRegularExpression('/set "ENV=dev"\s*\nset \/p/i', $this->batContent());
    }

    public function test_development_and_production_branches_both_enter_the_common_flow(): void
    {
        // 两个环境选择分支都必须跳转到共同流程，不能从 dev 意外落入 prod。
        $content = $this->batContent();

        self::assertStringContainsString(":selected_prod\nendlocal\nset \"ENV=prod\"\ngoto start_flow", $content);
        self::assertStringContainsString(":selected_dev\nendlocal\nset \"ENV=dev\"\ngoto start_flow", $content);
    }

    public function test_batch_file_does_not_call_unregistered_artisan_release_commands(): void
    {
        // 当前版本由 docker/release 实现发布，不存在 heji:release 或 heji:version Artisan 命令。
        $content = $this->batContent();

        self::assertStringNotContainsString('heji:release', $content);
        self::assertStringNotContainsString('heji:version', $content);
    }
}
