<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeveloperPagesTest extends DatabaseTestCase
{
    public function test_non_developer_cannot_access_developer_tools(): void
    {
        // 开发工具页面只允许 developer 标记为 true 的账户访问。
        $this->actingAs(User::factory()->create())->get($this->site('shop', '/admin/dev/status'))->assertForbidden();
        $this->get($this->site('stock', '/admin/dev/audit'))->assertForbidden();
        $this->get($this->site('recipe', '/admin/dev/backups'))->assertForbidden();
    }

    public function test_developer_can_open_status_and_log_pages(): void
    {
        // 开发员可以读取系统状态、测试日志和错误日志。
        $user = $this->developer();
        DB::table('log_entries')->insert(['category' => '测试', 'scope' => 'feature', 'message' => 'Feature test entry']);

        $this->actingAs($user)->get($this->site('shop', '/admin/dev/status'))->assertOk();
        $this->get($this->site('shop', '/admin/dev/logs/tests'))->assertOk()->assertSee('Feature test entry');
        $this->get($this->site('shop', '/admin/dev/logs/errors'))->assertOk();
    }

    public function test_audit_table_parameter_is_whitelisted(): void
    {
        // 审计表名必须来自 pg_catalog，不能拼接任意用户输入。
        $user = $this->developer();
        $this->actingAs($user)->get($this->site('shop', '/admin/dev/audit'))->assertOk();
        $this->get($this->site('shop', '/admin/dev/audit?table=missing_table'))->assertSessionHasErrors('table');
    }

    public function test_backup_interval_is_validated_and_persisted(): void
    {
        // 备份间隔使用既有 settings 记录，避免唯一键冲突。
        $user = $this->developer();
        DB::table('settings')->updateOrInsert(['key' => 'backup_minutes'], ['value' => '1440']);

        $this->actingAs($user)->post($this->site('shop', '/admin/dev/backups/interval'), ['minutes' => 60])->assertRedirect();
        $this->assertDatabaseHas('settings', ['key' => 'backup_minutes', 'value' => '60']);
        $this->post($this->site('shop', '/admin/dev/backups/interval'), ['minutes' => 1])->assertSessionHasErrors('minutes');
    }

    public function test_log_creation_and_deletion_are_scoped_to_selected_category(): void
    {
        // 日志删除操作必须限定在所选分类内。
        $user = $this->developer();
        $this->actingAs($user)->post($this->site('shop', '/admin/dev/logs/tests'), [
            'scope' => 'unit', 'message' => 'Generated feature log',
        ])->assertRedirect();

        $id = DB::table('log_entries')->where('scope', 'unit')->value('id');
        $this->delete($this->site('shop', '/admin/dev/logs/tests/'.$id))->assertRedirect();
        $this->assertDatabaseMissing('log_entries', ['id' => $id]);
    }
}
