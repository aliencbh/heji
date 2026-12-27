<?php

namespace App\common\Services;

interface DatabaseBackupDumper
{
    /**
     * Write a complete PostgreSQL dump to the supplied private path.
     *
     * @throws DatabaseBackupException
     */
    public function dump(string $path): void;
}
