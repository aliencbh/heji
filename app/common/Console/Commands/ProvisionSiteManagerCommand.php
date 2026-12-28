<?php

namespace App\common\Console\Commands;

use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProvisionSiteManagerCommand extends Command
{
    protected $signature = 'heji:manager:provision';

    protected $description = 'Interactively provision or confirm the reserved manager account #2';

    public function handle(CreateSiteAdministrator $creator): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Interactive input is required.');

            return self::FAILURE;
        }

        try {
            $profile = $creator->assertTarget();

            if (User::query()->whereKey(User::MANAGER_ID)->exists()) {
                $this->warn('Account #2 already exists. Confirm its owner before granting manager identity.');

                if (! $this->confirm('Confirm the existing account #2 for '.$profile->value.'?', false)) {
                    $this->info('Cancelled.');

                    return self::FAILURE;
                }

                $username = $this->ask('Existing account username');
                $email = $this->ask('Existing account email');

                if (! is_string($username) || ! is_string($email)) {
                    $this->error('Invalid or incomplete input.');

                    return self::FAILURE;
                }

                $creator->confirmManager($username, $email);
                $mode = 'confirm';
            } else {
                if (! $this->confirm('Create reserved manager account #2 for '.$profile->value.'?', false)) {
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

                $creator->createManager($username, $email, $password, $confirmation);
                $mode = 'create';
            }
        } catch (Throwable) {
            $this->error('Manager provisioning failed. Check the selected site, developer account and manager account requirements.');

            return self::FAILURE;
        }

        // Record the privileged operation without usernames, email addresses
        // or credentials. Never include the original exception in output.
        Log::notice('Reserved manager identity provisioned.', [
            'site' => $profile->value,
            'user_id' => User::MANAGER_ID,
            'mode' => $mode,
        ]);

        $this->info($mode === 'create'
            ? 'Manager account #2 created. Verify its email before using manager permissions.'
            : 'Existing verified account #2 confirmed as manager.');

        return self::SUCCESS;
    }
}
