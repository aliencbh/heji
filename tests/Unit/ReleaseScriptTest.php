<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ReleaseScriptTest extends TestCase
{
    public function test_release_uses_a_non_blocking_lock_and_cleanup_trap(): void
    {
        // 发布必须拒绝并发执行，并确保失败时清理隔离容器和临时凭据。
        $script = file_get_contents(dirname(__DIR__, 2).'/docker/release');

        self::assertStringContainsString('flock -n 9', $script);
        self::assertStringContainsString('trap cleanup EXIT', $script);
    }

    public function test_production_switch_happens_only_after_candidate_acceptance(): void
    {
        // 候选测试、HTTPS 验收与备份恢复必须发生在生产切换之前。
        $script = file_get_contents(dirname(__DIR__, 2).'/docker/release');
        $tests = strpos($script, '"${testdc[@]}" run --rm tests');
        $liveMigration = strpos($script, '"${live[@]}" run --rm --no-deps -T migrate');

        self::assertNotFalse($tests);
        self::assertNotFalse($liveMigration);
        self::assertLessThan($liveMigration, $tests);
    }
}
