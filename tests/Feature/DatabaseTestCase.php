<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (RefreshDatabaseState::$migrated) {
            return;
        }

        if (app()->environment() !== 'testing' ||
            config('database.default') !== 'pgsql' ||
            config('database.connections.pgsql.database') !== 'heji_test') {
            throw new \RuntimeException('Feature tests require the isolated PostgreSQL database heji_test.');
        }

        // 清除测试库旧审计 schema，避免重复执行非幂等的 schema.sql 初始迁移。
        DB::statement('DROP SCHEMA IF EXISTS audit CASCADE');
    }

    protected function developer(): User
    {
        return User::factory()->create(['developer' => true]);
    }

    protected function site(string $site, string $path = '/'): string
    {
        return 'http://'.$site.'.laravel.demo'.$path;
    }
}
