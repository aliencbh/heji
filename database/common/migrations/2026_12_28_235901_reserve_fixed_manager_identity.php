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
            DB::statement('LOCK TABLE public.users IN ACCESS EXCLUSIVE MODE');

            Schema::table('users', function (Blueprint $table): void {
                $table->timestampTz('manager_confirmed_at')->nullable();
            });

            // Existing ID 2 is deliberately left unconfirmed.
            DB::statement('ALTER TABLE public.users ADD CONSTRAINT users_fixed_manager_identity_check CHECK (manager_confirmed_at IS NULL OR id = 2)');

            // Reserve both IDs for explicit provisioning. Never move a sequence
            // backwards or reuse IDs from deleted or rolled-back accounts.
            DB::unprepared(<<<'SQL'
                DO $reserve_ids$
                DECLARE
                    user_sequence regclass;
                    previous_value bigint;
                    previous_called boolean;
                    next_id bigint;
                    highest_id bigint;
                BEGIN
                    user_sequence := pg_get_serial_sequence('public.users', 'id')::regclass;
                    IF user_sequence IS NULL THEN
                        RAISE EXCEPTION 'Missing users ID sequence';
                    END IF;

                    EXECUTE format('SELECT last_value, is_called FROM %s', user_sequence)
                        INTO previous_value, previous_called;
                    SELECT COALESCE(MAX(id), 0) INTO highest_id FROM public.users;

                    next_id := GREATEST(
                        3::bigint,
                        highest_id + 1,
                        previous_value + CASE WHEN previous_called THEN 1 ELSE 0 END
                    );

                    EXECUTE format(
                        'ALTER SEQUENCE %s MINVALUE 3 START WITH 3 RESTART WITH %s NO CYCLE',
                        user_sequence,
                        next_id
                    );
                END;
                $reserve_ids$;
                SQL);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement('ALTER TABLE public.users DROP CONSTRAINT users_fixed_manager_identity_check');
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('manager_confirmed_at');
            });

            // Deliberately retain the sequence reservation: rolling back
            // must not make either privileged ID available to registration.
        });
    }
};
