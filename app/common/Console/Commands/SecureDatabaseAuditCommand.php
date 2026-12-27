<?php

namespace App\common\Console\Commands;

use App\common\Foundation\SiteDatabaseGuard;
use App\common\Foundation\SiteProfile;
use Illuminate\Console\Command;
use Illuminate\Database\Connectors\PostgresConnector;
use Illuminate\Support\Facades\File;
use PDOException;

final class SecureDatabaseAuditCommand extends Command
{
    protected $signature = 'heji:audit:secure {--administrator=postgres : PostgreSQL administrator role}';

    protected $description = 'Configure the audit trigger writer for the selected site database';

    public function handle(PostgresConnector $connector): int
    {
        $selected = config('heji.profile');
        if (! is_string($selected) || ($profile = SiteProfile::tryFrom($selected)) === null) {
            $this->error('Select a site with HEJI_SITE_PROFILE.');

            return self::FAILURE;
        }

        $identity = SiteDatabaseGuard::expectedIdentity($profile);
        $connection = config('database.connections.pgsql');
        if (! is_array($connection) || ($connection['database'] ?? null) !== $identity
            || ($connection['username'] ?? null) !== $identity) {
            $this->error('The PostgreSQL connection does not match the selected site.');

            return self::FAILURE;
        }

        $administrator = $this->option('administrator');
        if (! $this->input->isInteractive() || ! is_string($administrator)
            || $administrator === '' || $administrator === $identity) {
            $this->error('Run interactively with a separate PostgreSQL administrator role.');

            return self::FAILURE;
        }

        $this->line('Configuring audit permissions for '.$identity.'.');
        $password = $this->secret('PostgreSQL administrator password', false);
        $sql = File::get(database_path('common/postgresql/secure_database_audit.sql'));

        try {
            $pdo = $connector->connect(array_replace($connection, [
                'username' => $administrator,
                'password' => $password ?? '',
            ]));
            unset($password);

            $pdo->beginTransaction();
            try {
                $pdo->exec($sql);
                $pdo->commit();
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        } catch (PDOException $exception) {
            $this->error(match ($exception->getCode()) {
                'HA001' => 'The audit writer role is already in use or has unsafe privileges.',
                'HA002' => 'The application role has direct audit-write or trigger-execute privileges. Review its grants.',
                '3F000', '42P01', '42883' => 'The audit schema is missing. Apply the site migrations first.',
                default => 'Audit permission setup failed (SQLSTATE '.$exception->getCode().').',
            });

            return self::FAILURE;
        }

        $this->info('Audit permissions configured for '.$identity.'.');

        return self::SUCCESS;
    }
}
