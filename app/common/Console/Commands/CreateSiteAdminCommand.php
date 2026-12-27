<?php

namespace App\common\Console\Commands;

use App\common\Services\CreateSiteAdministrator;
use Illuminate\Console\Command;
use Throwable;

final class CreateSiteAdminCommand extends Command
{
    protected $signature = 'heji:admin:create';

    protected $description = 'Interactively create a new administrator for the selected site';

    public function handle(CreateSiteAdministrator $creator): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Interactive input is required.');

            return self::FAILURE;
        }

        try {
            $profile = $creator->assertTarget();
            if (! $this->confirm('Create an administrator for '.$profile->value.'?')) {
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

            $creator->create($username, $email, $password, $confirmation);
        } catch (Throwable) {
            // Do not print SQL, validation input, password hashes or stack traces.
            $this->error('Administrator creation failed. Check the selected site, account, email and password requirements.');

            return self::FAILURE;
        }

        $this->info('Administrator created. Verify the email through the normal login flow before accessing the backend.');

        return self::SUCCESS;
    }
}
