<?php

namespace App\common\Console\Commands;

use App\common\Services\DatabaseBackupException;
use App\common\Services\DatabaseBackupManager;
use Illuminate\Console\Command;

final class DatabaseBackupCommand extends Command
{
    protected $signature = 'heji:database-backup';

    protected $description = '按网站备份设置创建完整 PostgreSQL 数据库备份';

    public function handle(DatabaseBackupManager $manager): int
    {
        if (config('heji.profile') === null) {
            $this->line('未选择网站，跳过数据库备份。');

            return self::SUCCESS;
        }

        if (! $manager->isDue()) {
            $this->line('数据库备份尚未到期。');

            return self::SUCCESS;
        }

        try {
            $backup = $manager->create();
        } catch (DatabaseBackupException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('已创建数据库备份 '.$backup->file_name);

        return self::SUCCESS;
    }
}
