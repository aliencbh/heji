<?php

declare(strict_types=1);

require __DIR__.'/update-boost.php';

$cases = [
    ['local', 0, 0, 1],
    ['local', 1, 1, 1],
    ['local', 2, 2, 1],
    ['testing', 1, 0, 0],
    ['production', 1, 0, 0],
    ['staging', 1, 0, 0],
    ['', 1, 0, 0],
];

foreach ($cases as [$environment, $result, $expected, $expectedCalls]) {
    $calls = 0;
    $actual = hejiUpdateBoost($environment, static function () use (&$calls, $result): int {
        $calls++;

        return $result;
    });

    if ($actual !== $expected || $calls !== $expectedCalls) {
        throw new RuntimeException('Boost environment or exit code test failed.');
    }
}

try {
    hejiUpdateBoost('local', static function (): int {
        throw new LogicException('Update failed.');
    });
    throw new RuntimeException('Boost exception was swallowed.');
} catch (LogicException $exception) {
    if ($exception->getMessage() !== 'Update failed.') {
        throw $exception;
    }
}

echo "8 Boost update tests passed.\n";
