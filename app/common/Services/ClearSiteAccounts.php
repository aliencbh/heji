<?php

namespace App\common\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ClearSiteAccounts
{
    /**
     * Delete all account data from the selected site's database.
     */
    public function clear(): int
    {
        return DB::transaction(function (): int {
            $count = User::query()->count();

            DB::table('sessions')->delete();
            DB::table('password_reset_tokens')->delete();
            DB::table('passkeys')->delete();
            DB::table('team_invitations')->delete();
            DB::table('team_members')->delete();
            DB::table('teams')->delete();
            User::query()->delete();

            return $count;
        });
    }
}
