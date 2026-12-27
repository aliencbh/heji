<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE heji_audit.backend_database_backups
                PARTITION OF public.heji_database_audit FOR VALUES IN ('backend_database_backups');

            CREATE TRIGGER heji_audit_before_change
                BEFORE UPDATE OR DELETE ON public.backend_database_backups
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,file_name,status,file_size,sha256,started_at,completed_at,created_by,created_at,updated_at'
                );

            CREATE TRIGGER heji_audit_after_insert
                AFTER INSERT ON public.backend_database_backups
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,file_name,status,file_size,sha256,started_at,completed_at,created_by,created_at,updated_at'
                );

            CREATE TABLE heji_audit.backend_backup_settings
                PARTITION OF public.heji_database_audit FOR VALUES IN ('backend_backup_settings');

            CREATE TRIGGER heji_audit_before_change
                BEFORE UPDATE OR DELETE ON public.backend_backup_settings
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,enabled,interval_minutes,updated_by,created_at,updated_at'
                );

            CREATE TRIGGER heji_audit_after_insert
                AFTER INSERT ON public.backend_backup_settings
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,enabled,interval_minutes,updated_by,created_at,updated_at'
                );
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS heji_audit_before_change ON public.backend_database_backups;
            DROP TRIGGER IF EXISTS heji_audit_after_insert ON public.backend_database_backups;
            DROP TABLE heji_audit.backend_database_backups;
            DROP TRIGGER IF EXISTS heji_audit_before_change ON public.backend_backup_settings;
            DROP TRIGGER IF EXISTS heji_audit_after_insert ON public.backend_backup_settings;
            DROP TABLE heji_audit.backend_backup_settings;
            SQL);
    }
};
