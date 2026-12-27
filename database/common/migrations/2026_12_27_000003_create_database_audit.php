<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var array<string, array{string, string}> */
    private const SOURCES = [
        'backend_categories' => ['id', 'id,name,active,created_at,updated_at'],
        'backend_roles' => ['id', 'id,name,system_key,pages,created_at,updated_at'],
        'users' => ['id', 'id,username,is_site_admin,backend_role_id,email_verified_at,two_factor_confirmed_at,created_at,updated_at'],
        'passkeys' => ['id', 'id,user_id,name,last_used_at,created_at,updated_at'],
        'password_reset_tokens' => ['', 'created_at'],
        'sessions' => ['', 'user_id,last_activity'],
        'cache' => ['', 'expiration'],
        'cache_locks' => ['', 'expiration'],
        'jobs' => ['id', 'id,attempts,reserved_at,available_at,created_at'],
        'job_batches' => ['id', 'id,total_jobs,pending_jobs,failed_jobs,cancelled_at,created_at,finished_at'],
        'failed_jobs' => ['id', 'id,failed_at'],
        'migrations' => ['id', 'id,migration,batch'],
    ];

    public function up(): void
    {
        // Keep the parent in public so Laravel's PostgreSQL database wipe also removes its partitions.
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA IF NOT EXISTS heji_audit;

            CREATE TABLE public.heji_database_audit (
                id bigint GENERATED ALWAYS AS IDENTITY,
                source_table text NOT NULL,
                operation text NOT NULL CHECK (operation IN ('INSERT', 'UPDATE', 'DELETE')),
                actor_id bigint,
                record_key text,
                occurred_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                before_data jsonb,
                after_data jsonb,
                PRIMARY KEY (source_table, id)
            ) PARTITION BY LIST (source_table);

            CREATE INDEX heji_database_audit_id ON public.heji_database_audit (id DESC);

            CREATE TABLE public.heji_database_audit_purges (
                id uuid PRIMARY KEY,
                actor_id bigint NOT NULL,
                source_table text,
                operation text,
                scope text NOT NULL,
                selection jsonb NOT NULL,
                deleted_count bigint NOT NULL DEFAULT 0,
                occurred_at timestamptz NOT NULL DEFAULT clock_timestamp()
            );

            CREATE OR REPLACE FUNCTION heji_audit.capture_row() RETURNS trigger
            LANGUAGE plpgsql SET search_path = pg_catalog AS $$
            DECLARE
                actor bigint := nullif(current_setting('heji.audit_actor', true), '')::bigint;
                previous jsonb;
                incoming jsonb;
                allowed text[] := string_to_array(TG_ARGV[1], ',');
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    SELECT coalesce(jsonb_object_agg(col.key, col.value), '{}'::jsonb)
                    INTO previous
                    FROM jsonb_each(to_jsonb(OLD)) AS col
                    WHERE col.key = ANY (allowed);
                END IF;

                IF TG_OP <> 'DELETE' THEN
                    SELECT coalesce(jsonb_object_agg(col.key, col.value), '{}'::jsonb)
                    INTO incoming
                    FROM jsonb_each(to_jsonb(NEW)) AS col
                    WHERE col.key = ANY (allowed);
                END IF;

                INSERT INTO public.heji_database_audit
                    (source_table, operation, actor_id, record_key, before_data, after_data)
                VALUES
                    (TG_TABLE_NAME, TG_OP, actor, coalesce(incoming ->> TG_ARGV[0], previous ->> TG_ARGV[0]), previous, incoming);

                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                RETURN NEW;
            END;
            $$;
            SQL);

        foreach (self::SOURCES as $table => [$key, $columns]) {
            // All trigger arguments and table names are fixed in this migration.
            DB::unprepared(<<<SQL
                CREATE TABLE heji_audit."{$table}"
                    PARTITION OF public.heji_database_audit FOR VALUES IN ('{$table}');

                CREATE TRIGGER heji_audit_before_change
                    BEFORE UPDATE OR DELETE ON public."{$table}"
                    FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row('{$key}', '{$columns}');

                CREATE TRIGGER heji_audit_after_insert
                    AFTER INSERT ON public."{$table}"
                    FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row('{$key}', '{$columns}');
                SQL);
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::SOURCES) as $table) {
            DB::unprepared(<<<SQL
                DROP TRIGGER IF EXISTS heji_audit_before_change ON public."{$table}";
                DROP TRIGGER IF EXISTS heji_audit_after_insert ON public."{$table}";
                SQL);
        }

        DB::unprepared(<<<'SQL'
            DROP TABLE public.heji_database_audit_purges;
            DROP TABLE public.heji_database_audit;
            DROP FUNCTION heji_audit.capture_row();
            DROP SCHEMA heji_audit;
            SQL);
    }
};
