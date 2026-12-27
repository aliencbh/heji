<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backend_test_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 16);
            $table->string('status', 16);
            $table->string('title', 160);
            $table->text('notes')->nullable();
            $table->jsonb('summary')->nullable();
            $table->char('report_hash', 64)->nullable();
            $table->timestampsTz();
            $table->unique(['scope', 'report_hash']);
            $table->index(['scope', 'id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE public.backend_test_logs
                ADD CONSTRAINT backend_test_logs_scope_check CHECK (scope IN ('common', 'frontend', 'backend')),
                ADD CONSTRAINT backend_test_logs_status_check CHECK (status IN ('passed', 'failed', 'skipped'));

            CREATE TABLE heji_audit.backend_test_logs
                PARTITION OF public.heji_database_audit FOR VALUES IN ('backend_test_logs');

            CREATE TRIGGER heji_audit_before_change
                BEFORE UPDATE OR DELETE ON public.backend_test_logs
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,scope,status,created_at,updated_at'
                );

            CREATE TRIGGER heji_audit_after_insert
                AFTER INSERT ON public.backend_test_logs
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,scope,status,created_at,updated_at'
                );
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('backend_test_logs');
        DB::unprepared('DROP TABLE heji_audit.backend_test_logs');
    }
};
