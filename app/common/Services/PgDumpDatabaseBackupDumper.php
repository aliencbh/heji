<?php

namespace App\common\Services;

use Symfony\Component\Process\Process;

final class PgDumpDatabaseBackupDumper implements DatabaseBackupDumper
{
    public function dump(string $path): void
    {
        $connection = config('database.connections.pgsql');
        if (! is_array($connection)) {
            throw new DatabaseBackupException('数据库备份配置不可用。');
        }

        $binary = (string) config('heji.backups.pg_dump_binary', 'pg_dump');
        if ($binary === '' || preg_match('/\A[A-Za-z0-9._\\\/:-]+\z/', $binary) !== 1) {
            throw new DatabaseBackupException('数据库备份程序配置不可用。');
        }

        $host = $connection['host'] ?? null;
        $port = $connection['port'] ?? null;
        $database = $connection['database'] ?? null;
        $username = $connection['username'] ?? null;
        $password = $connection['password'] ?? null;
        $sslMode = $connection['sslmode'] ?? 'prefer';
        if (! is_string($host) || ! is_string($database) || ! is_string($username)
            || ! is_string($password) || trim($password) === ''
            || ! (is_int($port) || (is_string($port) && ctype_digit($port)))
            || ! is_string($sslMode)) {
            throw new DatabaseBackupException('数据库备份连接配置不可用。');
        }

        $process = new Process([
            $binary,
            '--format=custom',
            '--no-owner',
            '--no-privileges',
            '--file',
            $path,
            '--host',
            $host,
            '--port',
            (string) $port,
            '--username',
            $username,
            $database,
        ], base_path(), [
            'PGPASSWORD' => $password,
            'PGSSLMODE' => $sslMode,
        ]);
        $process->setTimeout((float) config('heji.backups.timeout', 3600));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new DatabaseBackupException('数据库备份失败，请检查 PostgreSQL 连接和 pg_dump。');
        }
    }
}
