<?php

namespace App\common\Console\Commands;

use App\common\Models\BackendRole;
use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class GrantSiteDeveloperCommand extends Command
{
    protected $signature = 'heji:developer:grant
        {user : ID of the site account}
        {--bootstrap : Promote verified account #1 to site administrator and developer}
        {--revoke : Remove developer access from the account}';

    protected $description = 'Grant or revoke developer access in the selected site database';

    public function handle(CreateSiteAdministrator $site): int
    {
        $userId = filter_var($this->argument('user'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $this->input->isInteractive() || $userId === false) {
            $this->error('Provide a valid administrator ID in an interactive session.');

            return self::FAILURE;
        }

        $bootstrap = (bool) $this->option('bootstrap');
        $revoke = (bool) $this->option('revoke');
        if ($bootstrap && ($userId !== 1 || $revoke)) {
            $this->error('Use --bootstrap only to grant access to account #1.');

            return self::FAILURE;
        }

        $action = $revoke ? 'Revoke' : 'Grant';
        $access = $bootstrap ? 'administrator and developer' : 'developer';

        try {
            $profile = $site->assertTarget();
            if (! $this->confirm($action.' '.$access.' access '.($revoke ? 'from' : 'to').' account #'.$userId.' in '.$profile->value.'?')) {
                return self::FAILURE;
            }

            $updated = DB::transaction(function () use ($userId, $bootstrap, $revoke): bool {
                $developer = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
                $user = User::query()->lockForUpdate()->find($userId);

                if ($user === null) {
                    return false;
                }

                $eligible = $revoke
                    ? $user->backend_role_id === $developer->id
                    : $user->email_verified_at !== null && ($bootstrap || $user->is_site_admin);

                return $eligible && $user->forceFill([
                    'backend_role_id' => $revoke ? null : $developer->id,
                    'is_site_admin' => $bootstrap || $user->is_site_admin,
                ])->save();
            });
        } catch (Throwable) {
            $this->error('Developer access change failed. Check the selected site, database migrations and account.');

            return self::FAILURE;
        }

        if (! $updated) {
            $this->error(match (true) {
                $bootstrap => 'Account #1 must exist and have a verified email address.',
                $revoke => 'No developer with that ID was found.',
                default => 'No verified site administrator with that ID was found.',
            });

            return self::FAILURE;
        }

        $this->info($revoke ? 'Developer access revoked.' : 'Developer access granted.');

        return self::SUCCESS;
    }
}
