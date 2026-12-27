<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendCategory;
use App\common\Models\BackendRole;
use App\common\Models\DatabaseAuditEntry;
use App\common\Services\DatabaseAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->auditUrl = 'https://shop.laravel.backend/database-audit';
});

function auditDeveloper(): User
{
    return User::factory()->create([
        'is_site_admin' => true,
        'backend_role_id' => BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole()->id,
    ]);
}

it('protects the audit list, details and deletion on every backend host', function (SiteProfile $profile, string $module, string $other) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/database-audit';
    $this->get($url)->assertRedirect('https://'.$module.'.laravel.backend/login');
    $administrator = User::factory()->create(['is_site_admin' => true]);
    $this->actingAs($administrator)->get($url)->assertForbidden();
    $this->get($url.'/users/1')->assertForbidden();
    $this->post($url.'/delete/confirm', ['scope' => 'filtered'])->assertForbidden();
    $this->delete($url)->assertForbidden();
    $this->get('https://'.$module.'.laravel.backend/')->assertOk()->assertDontSee('数据库日志');

    $this->actingAs(auditDeveloper())->get($url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('数据库日志')->assertSee('aria-current="page"', false);
    $this->get('https://'.$other.'.laravel.backend/database-audit')->assertNotFound();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('records creation, prior values and deletion with the authenticated operator and releases the connection context', function () {
    $developer = auditDeveloper();
    $this->actingAs($developer);
    $categories = 'https://shop.laravel.backend/categories';
    $this->post($categories, ['name' => '<script>测试</script>', 'active' => true])->assertStatus(303);
    $category = BackendCategory::query()->sole();
    $url = $categories.'/'.$category->id;
    $this->patch($url, ['name' => '更新后', 'active' => false])->assertStatus(303);
    $delete = $this->get($url.'/delete')->assertOk()->viewData('deleteUrl');
    $this->delete('https://shop.laravel.backend'.$delete)->assertStatus(303);

    $entries = DatabaseAuditEntry::query()->where('source_table', 'backend_categories')->orderBy('id')->get();
    expect($entries->pluck('operation')->all())->toBe(['INSERT', 'UPDATE', 'DELETE'])
        ->and($entries->pluck('actor_id')->unique()->all())->toBe([$developer->id])
        ->and($entries->pluck('record_key')->unique()->all())->toBe([(string) $category->id]);
    [$insert, $update, $deletion] = $entries->all();
    expect($insert->before_data)->toBeNull()
        ->and($insert->after_data['name'])->toBe('<script>测试</script>')
        ->and($update->before_data['name'])->toBe('<script>测试</script>')
        ->and($update->after_data['name'])->toBe('更新后')
        ->and($deletion->before_data['active'])->toBeFalse()
        ->and($deletion->after_data)->toBeNull()
        ->and($deletion->occurred_at->greaterThanOrEqualTo($insert->occurred_at))->toBeTrue();

    $this->get($this->auditUrl.'/backend_categories/'.$update->id)->assertOk()
        ->assertSee('变更前')->assertSee('变更后')->assertSee('&lt;script&gt;测试&lt;/script&gt;', false)
        ->assertDontSee('<script>测试</script>', false);
    $this->get($this->auditUrl.'/users/'.$update->id)->assertNotFound();
    $this->get($this->auditUrl.'/backend_categories/9223372036854775808')->assertNotFound();
    $this->get($this->auditUrl.'?source=not_a_table')->assertNotFound();

    DB::table('backend_categories')->insert(['name' => '系统任务', 'active' => true]);
    expect(DatabaseAuditEntry::query()->where('source_table', 'backend_categories')->latest('id')->firstOrFail()->actor_id)->toBeNull();
});

it('audits raw and bulk writes transactionally, omits credentials and installs same-name partitions', function () {
    $sources = app(DatabaseAudit::class)->sources();
    expect($sources)->toBe([
        'backend_backup_settings', 'backend_categories', 'backend_database_backups', 'backend_error_logs', 'backend_roles', 'backend_test_logs', 'cache', 'cache_locks', 'failed_jobs', 'job_batches',
        'jobs', 'migrations', 'passkeys', 'password_reset_tokens', 'sessions', 'users',
    ]);

    $user = User::factory()->create(['phone' => '13800138000']);
    DB::table('users')->where('id', $user->id)->update([
        'password' => 'exclude-password',
        'remember_token' => 'exclude-cookie',
        'two_factor_secret' => 'exclude-secret',
        'two_factor_recovery_codes' => 'exclude-codes',
    ]);
    $changes = DB::table('heji_audit.users')->where('record_key', (string) $user->id)->orderBy('id')->get();
    expect($changes->pluck('operation')->all())->toBe(['INSERT', 'UPDATE'])
        ->and($changes[1]->before_data)->not->toContain('password', 'remember_token', 'two_factor_secret', 'phone', 'email')
        ->and($changes[1]->after_data)->not->toContain('exclude-password', 'exclude-cookie', 'exclude-secret', 'exclude-codes');

    DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'exclude-reset', 'created_at' => now()]);
    $reset = DatabaseAuditEntry::query()->where('source_table', 'password_reset_tokens')->sole();
    expect($reset->record_key)->toBeNull()->and(array_keys($reset->after_data))->toBe(['created_at']);

    DB::table('backend_categories')->insert([
        ['name' => 'A', 'active' => true],
        ['name' => 'B', 'active' => true],
    ]);
    DB::table('backend_categories')->whereIn('name', ['A', 'B'])->update(['active' => false]);
    DB::table('backend_categories')->whereIn('name', ['A', 'B'])->delete();
    expect(DatabaseAuditEntry::query()->where('source_table', 'backend_categories')->count())->toBe(6);

    DB::beginTransaction();
    DB::table('backend_categories')->insert(['name' => 'rolled-back', 'active' => true]);
    DB::rollBack();
    expect(DatabaseAuditEntry::query()->where('source_table', 'backend_categories')->count())->toBe(6);

    $result = DB::table('users')->insertOrIgnore([
        'username' => $user->username, 'email' => 'another@example.test', 'password' => 'unused',
    ]);
    expect($result)->toBe(0)
        ->and(DB::table('heji_audit.users')->where('record_key', (string) $user->id)->count())->toBe(2);
});

it('filters and paginates, and only deletes the signed selected entries once', function () {
    $developer = auditDeveloper();
    $this->actingAs($developer);
    for ($i = 1; $i <= 26; $i++) {
        BackendCategory::query()->create(['name' => '分类 '.$i, 'active' => true]);
    }
    $filter = '?source=backend_categories&operation=INSERT';
    $entries = app(DatabaseAudit::class)->filtered(['source' => 'backend_categories', 'operation' => 'INSERT'])->orderBy('id')->get();
    $first = $entries->first();
    $last = $entries->last();
    $url = $this->auditUrl;

    $this->get($url.$filter)->assertOk()->assertSee('全选本页日志')->assertSee('查看日志 '.$last->id)
        ->assertDontSee('value="'.$first->id.'" aria-label="勾选日志', false);
    $this->get($url.$filter.'&page=2')->assertOk()->assertSee('查看日志 '.$first->id);
    $this->from($url.$filter)->post($url.'/delete/confirm', ['scope' => 'selected'])->assertRedirect($url.$filter)
        ->assertSessionHasErrors('ids');
    $this->postJson($url.'/delete/confirm', ['scope' => 'selected', 'ids' => [$first->id, $first->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('ids.0');

    $confirm = $this->post($url.'/delete/confirm', [
        'scope' => 'selected', 'source' => 'backend_categories', 'operation' => 'INSERT', 'ids' => [$first->id, $last->id],
    ])->assertOk()->assertSee('确定删除已勾选的 2 条')->assertSee('name="_token"', false)->viewData('deleteUrl');
    $signed = 'https://shop.laravel.backend'.$confirm;
    $this->delete($url)->assertForbidden();
    $this->delete($signed.'&upper=1000')->assertForbidden();
    $this->actingAs(auditDeveloper())->delete($signed)->assertForbidden();
    $this->actingAs($developer);
    config(['heji.profile' => SiteProfile::Shop->value]);
    $this->delete($signed)->assertForbidden();
    config(['heji.profile' => SiteProfile::ShopDev->value]);

    $this->delete($signed, ['scope' => 'filtered', 'upper' => $last->id + 10])->assertStatus(303);
    expect(DatabaseAuditEntry::query()->where('source_table', 'backend_categories')->count())->toBe(24);
    $this->delete($signed)->assertStatus(303)->assertSessionHas('audit_status', '这次删除确认已使用。');
    $receipt = DB::table('heji_database_audit_purges')->sole();
    expect($receipt->actor_id)->toBe($developer->id)->and($receipt->deleted_count)->toBe(2);
});

it('confirms every row in the filter across pages while preserving newer and unrelated log entries', function () {
    $this->actingAs(auditDeveloper());
    for ($i = 1; $i <= 26; $i++) {
        BackendCategory::query()->create(['name' => '全选 '.$i, 'active' => true]);
    }
    $filter = ['source' => 'backend_categories', 'operation' => 'INSERT'];
    $this->postJson($this->auditUrl.'/delete/confirm', ['scope' => 'filtered', 'source' => 'sessions'])
        ->assertUnprocessable()->assertJsonValidationErrors('ids');
    $data = [...$filter, 'scope' => 'filtered'];
    $signed = 'https://shop.laravel.backend'.$this->post($this->auditUrl.'/delete/confirm', $data)
        ->assertOk()->assertSee('约有 26 条')->viewData('deleteUrl');

    $category = BackendCategory::query()->create(['name' => '确认之后新增', 'active' => true]);
    $category->update(['active' => false]);
    $this->delete($signed)->assertStatus(303);
    expect(app(DatabaseAudit::class)->filtered($filter)->count())->toBe(1)
        ->and(app(DatabaseAudit::class)->filtered(['source' => 'backend_categories', 'operation' => 'UPDATE'])->count())->toBe(1)
        ->and(BackendCategory::query()->count())->toBe(27);

    $expired = 'https://shop.laravel.backend'.$this->post($this->auditUrl.'/delete/confirm', $data)->viewData('deleteUrl');
    $this->travel(11)->minutes();
    $this->delete($expired)->assertForbidden();
    $this->travelBack();
});

it('can reverse and reapply the audit migration without changing source rows', function () {
    $category = BackendCategory::query()->create(['name' => '保留', 'active' => true]);
    $migration = require database_path('common/migrations/2026_12_27_000003_create_database_audit.php');
    $errorLogs = require database_path('common/migrations/2026_12_27_000004_create_backend_error_logs.php');
    $testLogs = require database_path('common/migrations/2026_12_27_000005_create_backend_test_logs.php');
    $backups = require database_path('common/migrations/2026_12_27_000006_create_backend_database_backups.php');
    $backupAudit = require database_path('common/migrations/2026_12_27_000007_add_backend_backup_audit.php');
    $testLogs->down();
    $errorLogs->down();
    $backupAudit->down();
    $backups->down();
    $migration->down();
    expect(Schema::hasTable('heji_database_audit'))->toBeFalse()
        ->and(Schema::hasTable('heji_audit.users'))->toBeFalse();
    $this->assertModelExists($category);

    $migration->up();
    $backups->up();
    $backupAudit->up();
    expect(Schema::hasTable('heji_audit.backend_categories'))->toBeTrue();
    $category->update(['name' => '重新开始']);
    expect(app(DatabaseAudit::class)->filtered(['source' => 'backend_categories'])->sole()->before_data['name'])->toBe('保留');
});
