<?php

namespace App\common\Services;

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendDatabaseBackup;
use App\common\Models\BackendDatabaseBackupSetting;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

final class DatabaseBackupManager
{
    public function __construct(private readonly DatabaseBackupDumper $dumper)
    {
    }

    public function settings(): BackendDatabaseBackupSetting
    {
        return BackendDatabaseBackupSetting::query()->firstOrCreate(
            ['id' => BackendDatabaseBackupSetting::SINGLETON_ID],
            ['enabled' => true, 'interval_minutes' => 1440],
        );
    }

    public function updateSettings(bool $enabled, int $intervalMinutes, int $actor): BackendDatabaseBackupSetting
    {
        if ($intervalMinutes < 1 || $intervalMinutes > 43200) {
            throw new DatabaseBackupException('自动备份间隔必须在 1 到 43200 分钟之间。');
        }

        return DB::transaction(function () use ($enabled, $intervalMinutes, $actor): BackendDatabaseBackupSetting {
            $settings = BackendDatabaseBackupSetting::query()->lockForUpdate()->firstOrCreate(
                ['id' => BackendDatabaseBackupSetting::SINGLETON_ID],
                ['enabled' => true, 'interval_minutes' => 1440],
            );
            $settings->forceFill([
                'enabled' => $enabled,
                'interval_minutes' => $intervalMinutes,
                'updated_by' => $actor,
            ])->save();

            return $settings->refresh();
        }, attempts: 3);
    }

    public function isDue(): bool
    {
        $settings = $this->settings();
        if (! $settings->enabled) {
            return false;
        }

        $last = BackendDatabaseBackup::query()->latest('started_at')->first();
        if ($last === null) {
            return true;
        }

        $now = now();
        if ($last->started_at->isFuture()) {
            return false;
        }

        return $last->started_at->diffInMinutes($now) >= $settings->interval_minutes;
    }

    /** @throws DatabaseBackupException */
    public function create(?int $actor = null): BackendDatabaseBackup
    {
        $profile = SiteProfile::tryFrom((string) config('heji.profile'));
        if ($profile === null) {
            throw new DatabaseBackupException('未选择可备份的网站。');
        }

        $lock = Cache::lock($this->lockKey($profile), (int) config('heji.backups.lock_seconds', 3600));
        try {
            if (! $lock->get()) {
                throw new DatabaseBackupException('已有备份任务正在执行，请稍后再试。');
            }

            return $this->createLocked($profile, $actor);
        } catch (LockTimeoutException) {
            throw new DatabaseBackupException('已有备份任务正在执行，请稍后再试。');
        } finally {
            optional($lock)->release();
        }
    }

    public function delete(BackendDatabaseBackup $backup): void
    {
        if ($backup->status === BackendDatabaseBackup::RUNNING) {
            throw new DatabaseBackupException('进行中的备份不能删除。');
        }

        $path = $this->pathFor($backup->file_name);
        if (File::exists($path) && ! File::delete($path)) {
            throw new DatabaseBackupException('备份文件删除失败。');
        }

        $backup->delete();
    }

    public function pathFor(string $fileName): string
    {
        if (preg_match('/\A[0-9]{12}(?:-[0-9]{2})?\.dump\z/', $fileName) !== 1) {
            throw new DatabaseBackupException('备份文件名无效。');
        }

        $directory = $this->directory();
        File::ensureDirectoryExists($directory, 0700, true);
        $root = realpath($directory);
        if ($root === false) {
            throw new DatabaseBackupException('备份目录不可用。');
        }

        return $root.DIRECTORY_SEPARATOR.$fileName;
    }

    private function createLocked(SiteProfile $profile, ?int $actor): BackendDatabaseBackup
    {
        $fileName = $this->nextFileName();
        $finalPath = $this->pathFor($fileName);
        $temporaryPath = $finalPath.'.'.Str::uuid().'.part';
        $startedAt = now();
        $backup = BackendDatabaseBackup::query()->create([
            'file_name' => $fileName,
            'status' => BackendDatabaseBackup::RUNNING,
            'started_at' => $startedAt,
            'created_by' => $actor,
        ]);

        try {
            $this->dumper->dump($temporaryPath);
            if (! File::exists($temporaryPath) || ($size = File::size($temporaryPath)) < 1) {
                throw new DatabaseBackupException('数据库备份文件为空。');
            }

            $hash = hash_file('sha256', $temporaryPath);
            if (! is_string($hash)) {
                throw new DatabaseBackupException('无法校验数据库备份文件。');
            }

            if (! rename($temporaryPath, $finalPath)) {
                throw new DatabaseBackupException('无法保存数据库备份文件。');
            }

            return tap($backup)->update([
                'status' => BackendDatabaseBackup::COMPLETED,
                'file_size' => $size,
                'sha256' => $hash,
                'completed_at' => now(),
            ]);
        } catch (Throwable $exception) {
            if (File::exists($temporaryPath)) {
                File::delete($temporaryPath);
            }

            $message = $exception instanceof DatabaseBackupException
                ? $exception->getMessage()
                : '数据库备份执行失败。';
            $backup->forceFill([
                'status' => BackendDatabaseBackup::FAILED,
                'failure_message' => $message,
                'completed_at' => now(),
            ])->save();

            if ($exception instanceof DatabaseBackupException) {
                throw $exception;
            }

            throw new DatabaseBackupException('数据库备份执行失败。', previous: $exception);
        }
    }

    private function nextFileName(): string
    {
        $base = now()->utc()->format('ymdHis');
        $fileName = $base.'.dump';
        $suffix = 0;

        while (BackendDatabaseBackup::query()->where('file_name', $fileName)->exists() || File::exists($this->pathFor($fileName))) {
            $suffix++;
            $fileName = $base.'-'.str_pad((string) $suffix, 2, '0', STR_PAD_LEFT).'.dump';
        }

        return $fileName;
    }

    private function directory(): string
    {
        $root = rtrim((string) config('heji.backups.directory', storage_path('app/private/database-backups')), DIRECTORY_SEPARATOR);
        $profile = SiteProfile::tryFrom((string) config('heji.profile'));
        $suffix = $profile === null ? 'native' : str_replace('.', '_', $profile->value);

        return $root.DIRECTORY_SEPARATOR.$suffix;
    }

    private function lockKey(SiteProfile $profile): string
    {
        return 'heji:database-backup:'.$profile->value;
    }
}
