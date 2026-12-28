<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_role_admin')->default(false);
            });

            DB::unprepared(<<<'SQL'
                ALTER TABLE public.users ADD CONSTRAINT users_role_admin_member_check
                    CHECK (NOT is_role_admin OR (
                        id > 2 AND backend_role_id IS NOT NULL AND email_verified_at IS NOT NULL AND username IS NOT NULL
                    ));
                CREATE UNIQUE INDEX users_one_administrator_per_role
                    ON public.users (backend_role_id) WHERE is_role_admin;

                CREATE OR REPLACE FUNCTION public.heji_enforce_role_administrator() RETURNS trigger
                LANGUAGE plpgsql SET search_path = pg_catalog AS $$
                BEGIN
                    IF TG_OP = 'UPDATE' THEN
                        IF OLD.backend_role_id IS DISTINCT FROM NEW.backend_role_id
                            OR OLD.id IS DISTINCT FROM NEW.id
                            OR (OLD.email_verified_at IS NOT NULL AND NEW.email_verified_at IS NULL) THEN
                            NEW.is_role_admin := false;
                        END IF;
                    END IF;

                    IF NEW.is_role_admin AND NOT EXISTS (
                        SELECT 1 FROM public.backend_roles
                        WHERE id = NEW.backend_role_id AND system_key IS NULL AND name <> '经理'
                    ) THEN
                        RAISE EXCEPTION 'Role administrator must belong to an eligible business role'
                            USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END;
                $$;

                -- PostgreSQL executes same-kind triggers alphabetically.
                -- Clear the flag before the existing audit trigger reads NEW.
                CREATE TRIGGER aa_heji_enforce_role_administrator
                    BEFORE INSERT OR UPDATE OF backend_role_id, email_verified_at, is_role_admin, id
                    ON public.users FOR EACH ROW
                    EXECUTE FUNCTION public.heji_enforce_role_administrator();

                DROP TRIGGER heji_audit_before_change ON public.users;
                DROP TRIGGER heji_audit_after_insert ON public.users;
                CREATE TRIGGER heji_audit_before_change
                    BEFORE UPDATE OR DELETE ON public.users FOR EACH ROW
                    EXECUTE FUNCTION heji_audit.capture_row(
                        'id', 'id,username,is_site_admin,backend_role_id,email_verified_at,two_factor_confirmed_at,created_at,updated_at,is_role_admin'
                    );
                CREATE TRIGGER heji_audit_after_insert
                    AFTER INSERT ON public.users FOR EACH ROW
                    EXECUTE FUNCTION heji_audit.capture_row(
                        'id', 'id,username,is_site_admin,backend_role_id,email_verified_at,two_factor_confirmed_at,created_at,updated_at,is_role_admin'
                    );
                SQL);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            // Record revocation of all grants before removing the column.
            DB::table('users')->where('is_role_admin', true)->update(['is_role_admin' => false]);

            DB::unprepared(<<<'SQL'
                DROP TRIGGER aa_heji_enforce_role_administrator ON public.users;
                DROP FUNCTION public.heji_enforce_role_administrator();
                DROP INDEX public.users_one_administrator_per_role;
                ALTER TABLE public.users DROP CONSTRAINT users_role_admin_member_check;

                DROP TRIGGER heji_audit_before_change ON public.users;
                DROP TRIGGER heji_audit_after_insert ON public.users;
                CREATE TRIGGER heji_audit_before_change
                    BEFORE UPDATE OR DELETE ON public.users FOR EACH ROW
                    EXECUTE FUNCTION heji_audit.capture_row(
                        'id', 'id,username,is_site_admin,backend_role_id,email_verified_at,two_factor_confirmed_at,created_at,updated_at'
                    );
                CREATE TRIGGER heji_audit_after_insert
                    AFTER INSERT ON public.users FOR EACH ROW
                    EXECUTE FUNCTION heji_audit.capture_row(
                        'id', 'id,username,is_site_admin,backend_role_id,email_verified_at,two_factor_confirmed_at,created_at,updated_at'
                    );
                SQL);

            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_role_admin');
            });
        });
    }
};
