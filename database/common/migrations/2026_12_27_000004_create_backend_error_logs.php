<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backend_error_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 24);
            $table->string('level', 16);
            $table->string('source', 120);
            $table->text('message');
            $table->text('notes')->nullable();
            $table->boolean('resolved')->default(false);
            $table->timestampTz('occurred_at', 6);
            $table->char('fingerprint', 64)->nullable()->unique();
            $table->timestampsTz();
            $table->index(['occurred_at', 'id']);
            $table->index(['kind', 'occurred_at', 'id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE TABLE heji_audit.backend_error_logs
                PARTITION OF public.heji_database_audit FOR VALUES IN ('backend_error_logs');

            CREATE TRIGGER heji_audit_before_change
                BEFORE UPDATE OR DELETE ON public.backend_error_logs
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,kind,level,resolved,occurred_at,created_at,updated_at'
                );

            CREATE TRIGGER heji_audit_after_insert
                AFTER INSERT ON public.backend_error_logs
                FOR EACH ROW EXECUTE FUNCTION heji_audit.capture_row(
                    'id', 'id,kind,level,resolved,occurred_at,created_at,updated_at'
                );
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('backend_error_logs');
        DB::unprepared('DROP TABLE heji_audit.backend_error_logs');
    }
};
