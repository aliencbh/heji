<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Acquire the sequence lock before checking its value. Preserve each deployed site's counter.
        DB::statement('ALTER SEQUENCE users_id_seq START WITH 2');
        if ((int) DB::scalar('SELECT last_value FROM users_id_seq') === 1) {
            DB::statement('ALTER SEQUENCE users_id_seq RESTART WITH 2');
        }
        DB::statement('ALTER SEQUENCE users_id_seq MINVALUE 2');
    }

    public function down(): void
    {
        DB::statement('ALTER SEQUENCE users_id_seq MINVALUE 1 START WITH 1');
    }
};
