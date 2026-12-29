<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

it('runs the Docker database backup shell regression suite', function (): void {
    $root = dirname(__DIR__, 3);
    $finder = new ExecutableFinder;
    $extraDirs = [];

    if (PHP_OS_FAMILY === 'Windows') {
        foreach (['ProgramFiles', 'ProgramFiles(x86)', 'LOCALAPPDATA'] as $variable) {
            $directory = getenv($variable);
            if (is_string($directory) && $directory !== '') {
                $extraDirs[] = $directory.'/Git/bin';
                $extraDirs[] = $directory.'/Programs/Git/bin';
            }
        }
    }

    $shell = $finder->find('sh', null, $extraDirs);
    expect($shell)->not->toBeNull();

    $process = new Process(
        [$shell, 'tests/common/Shell/database-backup-test.sh'],
        $root,
        [
            'HEJI_SITE_PROFILE' => false,
            'HEJI_APP_ROOT' => false,
            'PG_DUMP_BINARY' => false,
        ],
    );
    $process->setTimeout(120);
    $process->mustRun();

    expect($process->getOutput())->toContain('ALL_TESTS_PASSED (24 cases)');
});

it('runs the six-profile Docker network guard regression suite', function (): void {
    $process = new Process(
        [PHP_BINARY, 'tests/common/Shell/docker-network-guard-test.php'],
        dirname(__DIR__, 3),
        [
            'HEJI_SITE_PROFILE' => false,
            'HEJI_DOCKER_NETWORK' => false,
        ],
    );
    $process->setTimeout(120);
    $process->mustRun();

    expect($process->getOutput())->toContain('ALL_DOCKER_NETWORK_TESTS_PASSED (261 cases)');
});

it('rejects the installed Docker guards as the unmodified source baseline', function (): void {
    $root = dirname(__DIR__, 3);
    $process = new Process(
        [PHP_BINARY, 'tests/common/Shell/docker-network-guard-test.php', '--verify-original', $root],
        $root,
        ['HEJI_SITE_PROFILE' => false, 'HEJI_DOCKER_NETWORK' => false],
    );
    $process->setTimeout(30);
    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('BASELINE_MISMATCH: SiteDatabaseGuard.php');
});
