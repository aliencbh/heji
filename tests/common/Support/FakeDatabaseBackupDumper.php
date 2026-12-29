<?php

namespace Tests\common\Support;

use App\common\Services\DatabaseBackupDumper;
use App\common\Services\DatabaseBackupException;
use Illuminate\Support\Facades\File;

final class FakeDatabaseBackupDumper implements DatabaseBackupDumper
{
    public function __construct(public bool $fail = false, public string $contents = 'complete PostgreSQL dump') {}

    public function dump(string $path): void
    {
        if ($this->fail) {
            throw new DatabaseBackupException('测试备份失败。');
        }

        File::put($path, $this->contents);
    }
}
