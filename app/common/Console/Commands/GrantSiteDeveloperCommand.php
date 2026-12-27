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
        {--revoke : Remove developer access from the account}';

    protected $description = 'Grant or revoke developer access in the selected site database';

    public function handle(CreateSiteAdministrator $site): int
    {
        $userId = filter_var($this->argument('user'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $this->input->isInteractive() || $userId === false) {
            $this->error('Provide a valid administrator ID in an interactive session.');

            return self::FAILURE;
        }

        $revoke = (bool) $this->option('revoke');
        $action = $revoke ? 'Revoke' : 'Grant';

        try {
            $profile = $site->assertTarget();
            if (! $this->confirm($action.' developer access '.($revoke ? 'from' : 'to').' account #'.$userId.' in '.$profile->value.'?')) {
                return self::FAILURE;
            }

            $updated = DB::transaction(function () use ($userId, $revoke): bool {
                $developer = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();
                $user = User::query()->lockForUpdate()->find($userId);

                if ($user === null) {
                    return false;
                }

                $eligible = $revoke
                    ? $user->backend_role_id === $developer->id
                    : $user->is_site_admin && $user->email_verified_at !== null;

                return $eligible && $user->forceFill(['backend_role_id' => $revoke ? null : $developer->id])->save();
            });
        } catch (Throwable) {
            $this->error('Developer access change failed. Check the selected site, database migrations and account.');

            return self::FAILURE;
        }

        if (! $updated) {
            $this->error($revoke ? 'No developer with that ID was found.' : 'No verified site administrator with that ID was found.');

            return self::FAILURE;
        }

        $this->info($revoke ? 'Developer access revoked.' : 'Developer access granted.');

        return self::SUCCESS;
    }
}
