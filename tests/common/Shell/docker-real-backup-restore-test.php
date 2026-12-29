<?php

declare(strict_types=1);

use App\common\Models\BackendDatabaseBackup;
use App\common\Services\DatabaseBackupDumper;
use App\common\Services\DatabaseBackupManager;
use App\common\Services\PgDumpDatabaseBackupDumper;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\common\Support\TestDatabaseGuard;

function verifyBackupCondition(bool $condition, string $label): void
{
    if (! $condition) {
        throw new LogicException($label);
    }
    echo "PASS: {$label}\n";
}

$stage = 'RUNTIME';
try {
    $token = getenv('HEJI_DISPOSABLE_BACKUP_TOKEN', true);
    $password = getenv('DB_PASSWORD', true);
    if (! is_string($token) || preg_match('/\A[a-f0-9]{32}\z/', $token) !== 1
        || ! is_string($password) || preg_match('/\A[a-f0-9]{32}\z/', $password) !== 1
        || getenv('APP_ENV', true) !== 'testing'
        || getenv('HEJI_SITE_PROFILE', true) !== false
        || ! function_exists('posix_geteuid') || posix_geteuid() === 0
        || ! is_file(getcwd().'/.env.testing')) {
        throw new LogicException('disposable runtime required');
    }

    $stage = 'BOOTSTRAP';
    require getcwd().'/vendor/autoload.php';
    $app = require getcwd().'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $connection = config('database.connections.pgsql');
    TestDatabaseGuard::assertSafe(
        (string) config('app.env'),
        $app->environmentFile(),
        $app->configurationIsCached(),
        (string) config('database.default'),
        $connection,
    );
    verifyBackupCondition(
        (string) $connection['port'] === '5432'
        && $connection['password'] === $password
        && config('heji.profile') === null
        && config('cache.default') === 'array',
        'isolated Laravel configuration',
    );
    $identity = DB::selectOne('select current_database() as database_name, current_user as user_name');
    TestDatabaseGuard::assertIdentity($identity->database_name, $identity->user_name);

    $stage = 'DISPOSABLE_DATABASE';
    $marker = 'heji-disposable-backup-'.$token;
    $source = DB::selectOne("select shobj_description(oid, 'pg_database') as marker from pg_database where datname = current_database()");
    verifyBackupCondition($source->marker === $marker, 'source database marker');
    $restore = new PDO(
        'pgsql:host=127.0.0.1;port=5432;dbname=heji_restore',
        'heji_testing',
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    $restoreMarker = $restore->query("select shobj_description(oid, 'pg_database') from pg_database where datname = current_database()")->fetchColumn();
    verifyBackupCondition($restoreMarker === $marker, 'restore database marker');
    verifyBackupCondition(
        (int) $restore->query("select count(*) from pg_tables where schemaname = 'public'")->fetchColumn() === 0,
        'empty restore database',
    );
    if (($argv[1] ?? '') === '--preflight') {
        echo "DISPOSABLE_DATABASE_PREFLIGHT_OK\n";
        exit(0);
    }
    if ($argc !== 1) {
        throw new LogicException('invalid test arguments');
    }

    $stage = 'FIXTURE';
    verifyBackupCondition(BackendDatabaseBackup::query()->count() === 0, 'empty backup history');
    DB::statement('create table public.heji_backup_probe (id integer primary key, payload text not null, amount numeric(12,2) not null)');
    DB::table('heji_backup_probe')->insert([
        ['id' => 1, 'payload' => 'fixture-one', 'amount' => '123.45'],
        ['id' => 2, 'payload' => 'fixture-two', 'amount' => '-0.01'],
    ]);
    verifyBackupCondition(DB::transactionLevel() === 0, 'committed fixture data');

    $stage = 'BACKUP';
    // Select a synthetic profile only after the dedicated test guard has passed.
    // No real site environment file or profile credentials are loaded.
    config([
        'heji.profile' => 'shop.dev',
        'heji.backups.directory' => storage_path('framework/testing/real-backup'),
        'heji.backups.pg_dump_binary' => 'pg_dump',
        'heji.backups.timeout' => 120,
        'heji.backups.lock_seconds' => 180,
    ]);
    verifyBackupCondition(app(DatabaseBackupDumper::class) instanceof PgDumpDatabaseBackupDumper, 'real pg_dump binding');
    $manager = app(DatabaseBackupManager::class);
    $settings = $manager->settings();
    $settings->forceFill(['enabled' => true, 'interval_minutes' => 1440])->save();
    verifyBackupCondition($manager->isDue(), 'first automatic backup due');
    verifyBackupCondition(Artisan::call('heji:database-backup') === 0, 'automatic backup command');
    $automatic = BackendDatabaseBackup::query()->sole();
    verifyBackupCondition($automatic->status === BackendDatabaseBackup::COMPLETED, 'automatic backup completed');
    $archive = $manager->pathFor($automatic->file_name);
    verifyBackupCondition(is_file($archive) && filesize($archive) > 0, 'nonempty real archive');
    verifyBackupCondition(hash_file('sha256', $archive) === $automatic->sha256, 'archive SHA256 matches record');
    verifyBackupCondition((int) $automatic->file_size === filesize($archive), 'archive size matches record');
    verifyBackupCondition(file_get_contents($archive, false, null, 0, 5) === 'PGDMP', 'PostgreSQL custom archive format');
    verifyBackupCondition(! $manager->isDue(), 'automatic interval enforced');
    verifyBackupCondition(Artisan::call('heji:database-backup') === 0 && BackendDatabaseBackup::query()->count() === 1, 'immediate duplicate skipped');
    $settings->forceFill(['enabled' => false])->save();
    verifyBackupCondition(! $manager->isDue(), 'disabled automatic backup');
    verifyBackupCondition(Artisan::call('heji:database-backup') === 0 && BackendDatabaseBackup::query()->count() === 1, 'disabled command skipped');
    $manual = $manager->create();
    verifyBackupCondition($manual->status === BackendDatabaseBackup::COMPLETED && $manual->id !== $automatic->id, 'manual backup still allowed');
    $manualArchive = $manager->pathFor($manual->file_name);
    verifyBackupCondition(is_file($manualArchive) && hash_file('sha256', $manualArchive) === $manual->sha256, 'manual archive checksum');

    $stage = 'RESTORE';
    $process = new Process([
        'pg_restore', '--exit-on-error', '--no-owner', '--no-privileges',
        '--host', '127.0.0.1', '--port', '5432', '--username', 'heji_testing',
        '--dbname', 'heji_restore', $archive,
    ], getcwd(), ['PGPASSWORD' => $password, 'PGSSLMODE' => 'disable']);
    $process->setTimeout(120);
    $process->run();
    verifyBackupCondition($process->isSuccessful(), 'pg_restore completed');
    $rows = $restore->query('select id, payload, amount::text as amount from public.heji_backup_probe order by id')->fetchAll(PDO::FETCH_ASSOC);
    verifyBackupCondition(
        count($rows) === 2
        && (int) $rows[0]['id'] === 1 && $rows[0]['payload'] === 'fixture-one' && $rows[0]['amount'] === '123.45'
        && (int) $rows[1]['id'] === 2 && $rows[1]['payload'] === 'fixture-two' && $rows[1]['amount'] === '-0.01',
        'restored fixture data exact match',
    );
    verifyBackupCondition(
        (int) $restore->query('select count(*) from public.backend_backup_settings')->fetchColumn() === 1,
        'restored backup settings table',
    );

    $stage = 'DELETE';
    $manager->delete($manual);
    verifyBackupCondition(! is_file($manualArchive) && ! BackendDatabaseBackup::query()->whereKey($manual->id)->exists(), 'manual archive and record deleted');
    $manager->delete($automatic);
    verifyBackupCondition(! is_file($archive) && BackendDatabaseBackup::query()->count() === 0, 'automatic archive and record deleted');
    echo "REAL_DATABASE_BACKUP_RESTORE_OK\n";
} catch (Throwable $error) {
    $label = $error::class === LogicException::class
        && preg_match('/\A[A-Za-z0-9 _-]{1,100}\z/', $error->getMessage()) === 1
        ? $error->getMessage()
        : 'operation failed';
    fwrite(STDERR, "REAL_BACKUP_TEST_FAILED: {$stage}: {$label}\n");
    exit(1);
}
