<?php

declare(strict_types=1);

function hejiPlatformReportPasses(string $json, int $exitCode, bool $windows): bool
{
    try {
        $rows = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return false;
    }

    if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
        return false;
    }

    $seen = [];
    $missing = false;
    foreach ($rows as $row) {
        if (! is_array($row) || ! isset($row['name'], $row['version'], $row['status'])
            || ! is_string($row['name']) || ! is_string($row['version'])
            || ! is_string($row['status']) || isset($seen[$row['name']])) {
            return false;
        }

        $name = $row['name'];
        $seen[$name] = true;
        if ($row['status'] === 'success') {
            continue;
        }

        if (! $windows || $row['status'] !== 'missing' || $row['version'] !== 'n/a'
            || ! in_array($name, ['ext-pcntl', 'ext-posix'], true)) {
            return false;
        }

        $missing = true;
    }

    return isset($seen['php'], $seen['ext-exif'])
        && $exitCode === ($missing ? 2 : 0);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $json = stream_get_contents(STDIN);
    $code = $argv[1] ?? '';
    if ($json === false || ! ctype_digit($code)
        || ! hejiPlatformReportPasses($json, (int) $code, PHP_OS_FAMILY === 'Windows')) {
        fwrite(STDERR, "Platform requirements failed.\n");
        exit(1);
    }

    echo "Platform requirements passed.\n";
}
