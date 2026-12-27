<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendDatabaseBackup;
use App\common\Services\DatabaseBackupDumper;
use App\common\Services\DatabaseBackupException;
use App\common\Services\DatabaseBackupManager;
use App\common\Services\PgDumpDatabaseBackupDumper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'heji.profile' => SiteProfile::ShopDev->value,
        'heji.backups.directory' => storage_path('framework/testing/database-backups'),
        'heji.backups.pg_dump_binary' => 'pg_dump',
    ]);
    File::deleteDirectory(config('heji.backups.directory'));
});

afterEach(function (): void {
    File::deleteDirectory(config('heji.backups.directory'));
});

it('rejects an invalid backup path before touching the filesystem', function () {
    $manager = app(DatabaseBackupManager::class);

    expect(fn () => $manager->pathFor('../escape.dump'))
        ->toThrow(DatabaseBackupException::class, '备份文件名无效。');
});

it('rejects unsafe pg_dump configuration without starting a process', function (array $configuration, ?string $binary) {
    config(['database.connections.pgsql' => $configuration]);
    if ($binary !== null) {
        config(['heji.backups.pg_dump_binary' => $binary]);
    }

    expect(fn () => app(PgDumpDatabaseBackupDumper::class)->dump(storage_path('framework/testing/backup.dump')))
        ->toThrow(DatabaseBackupException::class);
})->with([
    'missing connection' => [[], null],
    'invalid binary' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 5432, 'database' => 'heji_shop_dev', 'username' => 'heji_shop_dev', 'password' => 'secret'], 'pg dump'],
]);

it('refuses to create a backup without a selected site profile', function () {
    config(['heji.profile' => null]);

    expect(fn () => app(DatabaseBackupManager::class)->create())
        ->toThrow(DatabaseBackupException::class, '未选择可备份的网站。');
});

it('refuses to delete an in-progress backup', function () {
    $backup = BackendDatabaseBackup::query()->create([
        'file_name' => now()->format('ymdHis').'.dump',
        'status' => BackendDatabaseBackup::RUNNING,
        'started_at' => now(),
    ]);

    expect(fn () => app(DatabaseBackupManager::class)->delete($backup))
        ->toThrow(DatabaseBackupException::class, '进行中的备份不能删除。');
});
