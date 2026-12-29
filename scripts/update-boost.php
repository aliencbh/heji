<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Output\ConsoleOutput;

function hejiUpdateBoost(string $environment, callable $update): int
{
    if ($environment !== 'local') {
        return 0;
    }

    return $update();
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require __DIR__.'/../vendor/autoload.php';

    $app = require __DIR__.'/../bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    $environment = $app->environment();

    if ($environment !== 'local') {
        echo "Boost update skipped outside local environment.\n";
    }

    exit(hejiUpdateBoost($environment, static function () use ($kernel): int {
        return $kernel->call('boost:update', ['--ansi' => true], new ConsoleOutput);
    }));
}
