<?php

declare(strict_types=1);

require __DIR__.'/check-platform-requirements.php';

$base = [
    ['name' => 'php', 'version' => '8.6.0', 'status' => 'success'],
    ['name' => 'ext-exif', 'version' => '8.6.0', 'status' => 'success'],
];
$missing = ['name' => 'ext-pcntl', 'version' => 'n/a', 'status' => 'missing'];
$posix = ['name' => 'ext-posix', 'version' => 'n/a', 'status' => 'missing'];
$cases = [
    [$base, 0, false, true],
    [[...$base, $missing, $posix], 2, true, true],
    [[...$base, $missing], 2, false, false],
    [[...$base, $missing], 0, true, false],
    [[...$base, $missing], 1, true, false],
    [[...$base, array_replace($missing, ['name' => 'ext-gd'])], 2, true, false],
    [[...$base, array_replace($missing, ['status' => 'failed'])], 2, true, false],
    [[...$base, $base[0]], 0, true, false],
    [[], 0, true, false],
    [[$base[0]], 0, true, false],
    [[$base[0], array_replace($base[1], ['status' => 'missing', 'version' => 'n/a'])], 2, true, false],
];
foreach ($cases as $index => [$rows, $code, $windows, $expected]) {
    if (hejiPlatformReportPasses(json_encode($rows, JSON_THROW_ON_ERROR), $code, $windows) !== $expected) {
        throw new RuntimeException('Platform test failed: '.$index);
    }
}

if (hejiPlatformReportPasses('{', 0, true)) {
    throw new RuntimeException('Malformed JSON accepted.');
}

echo "12 platform report tests passed.\n";
