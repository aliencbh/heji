<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE public.users IN ACCESS EXCLUSIVE MODE');
            DB::statement('DROP INDEX public.users_one_administrator_per_role');
            DB::statement('CREATE INDEX users_role_administrators_by_role ON public.users (backend_role_id, id) WHERE is_role_admin');
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE public.users IN ACCESS EXCLUSIVE MODE');

            // Never silently revoke existing administrator grants on rollback.
            if (DB::table('users')->where('is_role_admin', true)
                ->select('backend_role_id')->groupBy('backend_role_id')->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException('Multiple role administrators exist. Refusing to restore the old uniqueness restriction.');
            }

            DB::statement('DROP INDEX public.users_role_administrators_by_role');
            DB::statement('CREATE UNIQUE INDEX users_one_administrator_per_role ON public.users (backend_role_id) WHERE is_role_admin');
        });
    }
};
