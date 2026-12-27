<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backend_database_backups', function (Blueprint $table): void {
            $table->id();
            $table->string('file_name', 80)->unique();
            $table->string('status', 16)->index();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->timestampTz('started_at', 6);
            $table->timestampTz('completed_at', 6)->nullable();
            $table->text('failure_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['started_at', 'id']);
        });

        Schema::create('backend_backup_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('interval_minutes')->default(1440);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        DB::table('backend_backup_settings')->insert([
            'id' => 1,
            'enabled' => true,
            'interval_minutes' => 1440,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('backend_backup_settings');
        Schema::dropIfExists('backend_database_backups');
    }
};
