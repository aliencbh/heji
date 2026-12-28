<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            // The flag is retained for historical audit/schema compatibility,
            // but no account should retain an implicit administrator grant.
            DB::table('users')
                ->where('is_site_admin', true)
                ->update(['is_site_admin' => false]);

            // The existing foreign key uses ON DELETE SET NULL. Explicitly
            // unlink the retired role as well, without deleting any user.
            $retired = DB::table('backend_roles')
                ->where('system_key', 'administrator');

            DB::table('users')
                ->whereIn('backend_role_id', (clone $retired)->select('id'))
                ->update(['backend_role_id' => null]);

            $retired->delete();
        });
    }

    public function down(): void
    {
        // Recreating grants would restore access without explicit approval.
        throw new RuntimeException('This security migration is irreversible. Restore a verified database backup if necessary.');
    }
};
