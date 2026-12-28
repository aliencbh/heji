<?php

namespace App\common\Console\Commands;

use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Console\Command;
use Throwable;

final class CreateSiteAdminCommand extends Command
{
    // Keep the old command name for existing deployment scripts.
    protected $signature = 'heji:admin:create';

    protected $description = 'Interactively create an account for the selected site without administrator privileges';

    public function handle(CreateSiteAdministrator $creator): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Interactive input is required.');

            return self::FAILURE;
        }

        try {
            $profile = $creator->assertTarget();
            if (! $this->confirm('Create an account for '.$profile->value.'? Account #1 is the reserved developer.')) {
                $this->info('Cancelled.');

                return self::FAILURE;
            }

            $username = $this->ask('Account');
            $email = $this->ask('Email');
            $password = $this->secret('Password (at least 16 characters)', false);
            $confirmation = $this->secret('Confirm password', false);

            if (! is_string($username) || ! is_string($email)
                || ! is_string($password) || ! is_string($confirmation)) {
                $this->error('Invalid or incomplete input.');

                return self::FAILURE;
            }

            $user = $creator->create($username, $email, $password, $confirmation);
        } catch (Throwable) {
            $this->error('Account creation failed. Check the selected site, account, email and password requirements.');

            return self::FAILURE;
        }

        $this->info($user->id === User::DEVELOPER_ID
            ? 'Reserved developer account created. Verify its email before accessing the backend.'
            : 'Account created. Verify its email and assign a business role before accessing the backend.');

        return self::SUCCESS;
    }
}
