<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'current_team_id')) {
            foreach (Schema::getForeignKeys('users') as $foreignKey) {
                if ($foreignKey['columns'] === ['current_team_id']) {
                    Schema::table('users', function (Blueprint $table) use ($foreignKey) {
                        $table->dropForeign($foreignKey['name']);
                    });
                }
            }

            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('current_team_id');
            });
        }

        Schema::dropIfExists('team_invitations');
        Schema::dropIfExists('team_members');
        Schema::dropIfExists('teams');
    }

    public function down(): void
    {
        // Team functionality is intentionally not restored.
    }
};
