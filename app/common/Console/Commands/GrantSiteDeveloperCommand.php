<?php

namespace App\common\Console\Commands;

use Illuminate\Console\Command;

final class GrantSiteDeveloperCommand extends Command
{
    protected $signature = 'heji:developer:grant
        {user : Previously accepted account ID}
        {--bootstrap : Previously accepted bootstrap option}
        {--revoke : Previously accepted revoke option}';

    protected $description = 'Explain the developer access rule for older deployments';

    public function handle(): int
    {
        $this->error('Developer access belongs to verified account #1 on each site.');

        return self::FAILURE;
    }
}
