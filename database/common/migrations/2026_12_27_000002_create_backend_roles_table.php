<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backend_roles', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 60)->unique();
            $table->string('system_key', 32)->nullable()->unique();
            $table->jsonb('pages');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignUlid('backend_role_id')->nullable()->index()->constrained('backend_roles')->nullOnDelete();
        });

        $roles = [
            '开发员' => 'developer',
            '管理员' => 'administrator',
            '经理' => null,
            '推广' => null,
            '人事' => null,
            '财务' => null,
            '仓库' => null,
            '物流' => null,
            '清洁' => null,
            '保安' => null,
        ];

        foreach ($roles as $name => $key) {
            DB::table('backend_roles')->insert([
                'id' => strtolower((string) Str::ulid()),
                'name' => $name,
                'system_key' => $key,
                'pages' => json_encode($key === 'administrator' ? [
                    'home', 'categories.index', 'categories.create', 'categories.edit', 'categories.delete', 'categories.download',
                ] : [], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('backend_role_id');
        });

        Schema::dropIfExists('backend_roles');
    }
};
