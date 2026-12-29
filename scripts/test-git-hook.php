<?php

declare(strict_types=1);

$config = json_decode(file_get_contents(__DIR__.'/../composer.json'), true, 512, JSON_THROW_ON_ERROR);
$hook = $config['extra']['hooks']['pre-commit'] ?? [];
$expected = [
    'set -e',
    "echo 'Running PHP code style and static analysis checks...'",
    'php vendor/bin/pint --parallel --test',
    'php vendor/phpstan/phpstan/phpstan.phar analyse --configuration=phpstan.neon --memory-limit=1G',
];

if ($hook !== $expected) {
    throw new RuntimeException('Unsafe or unexpected pre-commit configuration.');
}

echo "Git hook configuration test passed.\n";
