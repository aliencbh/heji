<?php

namespace App\common\Console\Commands;

use App\common\Foundation\SiteDatabaseGuard;
use App\common\Foundation\SiteMigrationGuard;
use App\common\Foundation\SiteProfile;
use Illuminate\Console\Command;
use Illuminate\Database\Connectors\PostgresConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDOException;
use RuntimeException;
use Throwable;

final class DeploySiteDatabaseCommand extends Command
{
    protected $signature = 'heji:database:deploy {--administrator=postgres : PostgreSQL administrator role}';

    protected $description = 'Apply the selected site migrations and PostgreSQL permissions';

    public function handle(PostgresConnector $connector): int
    {
        $selected = config('heji.profile');
        if (! is_string($selected) || ($profile = SiteProfile::tryFrom($selected)) === null) {
            $this->error('Select a site with HEJI_SITE_PROFILE.');

            return self::FAILURE;
        }

        $identity = SiteDatabaseGuard::expectedIdentity($profile);
        $configuration = config('database.connections.pgsql');
        if (config('database.default') !== 'pgsql' || ! is_array($configuration)
            || ($configuration['driver'] ?? null) !== 'pgsql'
            || ($configuration['database'] ?? null) !== $identity
            || ($configuration['username'] ?? null) !== $identity
            || ! in_array($configuration['url'] ?? null, [null, ''], true)) {
            $this->error('The PostgreSQL connection does not match the selected site.');

            return self::FAILURE;
        }

        $administrator = $this->option('administrator');
        if (! is_string($administrator) || $administrator === '' || $administrator === $identity) {
            $this->error('Use a separate PostgreSQL administrator role.');

            return self::FAILURE;
        }

        $password = $this->input->isInteractive()
            ? $this->secret('PostgreSQL administrator password', false)
            : getenv('HEJI_DATABASE_DEPLOY_PASSWORD', true);
        if (! is_string($password) || $password === '') {
            $this->error('Supply the PostgreSQL administrator password at the prompt or via HEJI_DATABASE_DEPLOY_PASSWORD for automation.');

            return self::FAILURE;
        }

        try {
            SiteMigrationGuard::assertSafe('migrate', [], database_path());

            $pdo = $connector->connect(array_replace($configuration, [
                'username' => $administrator,
                'password' => $password,
            ]));
            unset($password);

            $connection = DB::connection('pgsql');
            $connection->setPdo($pdo)->setReadPdo($pdo);

            try {
                $connection->transaction(function () use ($connection, $pdo, $administrator, $identity): void {
                    $target = $connection->selectOne(<<<'SQL'
                        SELECT pg_catalog.current_database() AS database_name,
                               current_user AS role_name,
                               (SELECT rolsuper FROM pg_catalog.pg_roles WHERE rolname = current_user) AS administrator
                        SQL);

                    if ($target?->database_name !== $identity || $target->role_name !== $administrator
                        || $target->administrator !== true) {
                        throw new RuntimeException('The connection must use the selected database and PostgreSQL administrator.');
                    }

                    $connection->statement("SET LOCAL lock_timeout TO '10s'");
                    $connection->select("SELECT pg_catalog.pg_advisory_xact_lock(pg_catalog.hashtext('heji:audit:secure'))");

                    if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
                        throw new RuntimeException('The site migrations failed.');
                    }

                    $pdo->exec(File::get(database_path('common/postgresql/grant_site_runtime.sql')));
                    $pdo->exec(File::get(database_path('common/postgresql/secure_database_audit.sql')));
                });
            } finally {
                DB::purge('pgsql');
            }
        } catch (Throwable $exception) {
            $this->error(match ((string) $exception->getCode()) {
                'HD001' => 'The selected site role is missing or has elevated privileges.',
                'HA001' => 'The audit writer role is already in use or has unsafe privileges.',
                'HA002' => 'The application role can write to the audit table or execute the trigger directly.',
                '42501' => 'The PostgreSQL administrator could not change the selected site database permissions.',
                '55P03' => 'The selected site database is busy. Retry the deployment.',
                default => $exception instanceof PDOException
                    ? 'Database deployment failed. Check the PostgreSQL connection and migrations.'
                    : 'Database deployment failed. Check the selected site and migration setup.',
            });

            return self::FAILURE;
        }

        $this->info('Database migrations and permissions applied for '.$identity.'.');

        return self::SUCCESS;
    }
}
