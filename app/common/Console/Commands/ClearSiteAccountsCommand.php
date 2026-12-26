<?php

namespace App\common\Console\Commands;

use App\common\Services\ClearSiteAccounts;
use App\common\Services\CreateSiteAdministrator;
use Illuminate\Console\Command;
use Throwable;

final class ClearSiteAccountsCommand extends Command
{
    protected $signature = 'heji:accounts:clear {--force : Skip the interactive confirmation}';

    protected $description = 'Delete all accounts and related account data from the selected site';

    public function handle(CreateSiteAdministrator $siteAdministrator, ClearSiteAccounts $clearer): int
    {
        if (! $this->input->isInteractive() && ! $this->option('force')) {
            $this->error('Interactive confirmation or --force is required.');

            return self::FAILURE;
        }

        try {
            $profile = $siteAdministrator->assertTarget();

            if (! $this->option('force')
                && ! $this->confirm('Delete every account from '.$profile->value.'?')) {
                $this->info('Cancelled.');

                return self::FAILURE;
            }

            $count = $clearer->clear();
        } catch (Throwable) {
            $this->error('Account cleanup failed. Verify the selected site and database identity.');

            return self::FAILURE;
        }

        $this->info("Removed {$count} accounts from {$profile->value}.");

        return self::SUCCESS;
    }
}
