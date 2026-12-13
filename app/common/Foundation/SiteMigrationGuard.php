<?php

namespace App\common\Foundation;

use RuntimeException;

final class SiteMigrationGuard
{
    /**
     * Restrict selected-site Artisan commands to the default migration scope.
     * This is a command policy, not a restriction on trusted PHP or SQL code.
     *
     * @param  array<string, mixed>  $options
     */
    public static function assertSafe(string $command, array $options, string $databasePath): void
    {
        if (in_array($command, [
            'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback',
            'db:wipe', 'db:seed', 'schema:dump',
        ], true)) {
            throw new RuntimeException('Selected site database maintenance command is prohibited.');
        }

        if (! in_array($command, ['migrate', 'migrate:status', 'migrate:install'], true)) {
            return;
        }

        if (! in_array($options['database'] ?? null, [null, 'pgsql'], true)
            || ($options['path'] ?? []) !== []
            || ($options['realpath'] ?? false) !== false) {
            throw new RuntimeException('Selected site migration scope override is prohibited.');
        }

        if ($command !== 'migrate') {
            return;
        }

        if (($options['schema-path'] ?? null) !== null
            || ($options['schema-only'] ?? false) !== false
            || ($options['seed'] ?? false) !== false
            || ($options['seeder'] ?? null) !== null
            || ($options['graceful'] ?? false) !== false) {
            throw new RuntimeException('Selected site migration options are prohibited.');
        }

        // Laravel may automatically load a dump on an empty database even
        // when no schema-path option was given. Use PHP migrations only.
        foreach (['pgsql-schema.dump', 'pgsql-schema.sql'] as $filename) {
            $path = $databasePath.'/schema/'.$filename;
            if (file_exists($path) || is_link($path)) {
                throw new RuntimeException('Selected site automatic schema loading is prohibited.');
            }
        }
    }
}
