<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendDatabaseBackup;
use App\common\Models\BackendDatabaseBackupSetting;
use App\common\Models\BackendRole;
use App\common\Services\DatabaseBackupDumper;
use App\common\Services\DatabaseBackupException;
use App\common\Services\DatabaseBackupManager;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(\Illuminate\Foundation\Testing\RefreshDatabase::class);

final class FakeDatabaseBackupDumper implements DatabaseBackupDumper
{
    public function __construct(public bool $fail = false, public string $contents = 'complete PostgreSQL dump')
    {
    }

    public function dump(string $path): void
    {
        if ($this->fail) {
            throw new DatabaseBackupException('测试备份失败。');
        }

        File::put($path, $this->contents);
    }
}

beforeEach(function (): void {
    $this->withoutVite();
    config([
        'heji.profile' => SiteProfile::ShopDev->value,
        'heji.backups.directory' => storage_path('framework/testing/database-backups'),
    ]);
    File::deleteDirectory(config('heji.backups.directory'));
    app()->instance(DatabaseBackupDumper::class, new FakeDatabaseBackupDumper);
});

afterEach(function (): void {
    File::deleteDirectory(config('heji.backups.directory'));
});

function databaseBackupDeveloper(): User
{
    return User::factory()->create([
        'is_site_admin' => true,
        'backend_role_id' => BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole()->id,
    ]);
}

it('protects the backup page and all actions with developer access on every backend', function (SiteProfile $profile, string $module, string $other) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/database-backups';
    $this->get($url)->assertRedirect('https://'.$module.'.laravel.backend/login');
    $administrator = User::factory()->create(['is_site_admin' => true]);
    $this->actingAs($administrator)->get($url)->assertForbidden();
    $this->post($url)->assertForbidden();
    $this->post($url.'/settings', ['enabled' => 1, 'interval_minutes' => 60])->assertForbidden();
    $this->get($url.'/1')->assertForbidden();
    $this->get('https://'.$other.'.laravel.backend/database-backups')->assertNotFound();

    $this->actingAs(databaseBackupDeveloper())->get($url)->assertOk()
        ->assertSee('数据库备份')->assertSee('自动备份设置')->assertSee('aria-current="page"', false);
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('creates a complete backup, records its checksum and allows a developer to download it', function () {
    $developer = databaseBackupDeveloper();
    $this->actingAs($developer);
    $url = 'https://shop.laravel.backend/database-backups';

    $this->post($url)->assertStatus(303);
    $backup = BackendDatabaseBackup::query()->sole();
    expect($backup->status)->toBe(BackendDatabaseBackup::COMPLETED)
        ->and($backup->file_name)->toMatch('/^[0-9]{12}(?:-[0-9]{2})?\.dump$/')
        ->and($backup->file_size)->toBeGreaterThan(0)
        ->and($backup->sha256)->toBe(hash('sha256', 'complete PostgreSQL dump'));

    $this->get($url.'/'.$backup->id)->assertOk()->assertSee($backup->file_name);
    $this->get($url.'/'.$backup->id.'/download')->assertDownload($backup->file_name);
});

it('saves the automatic interval, filters by an inclusive date range and skips a backup until due', function () {
    $developer = databaseBackupDeveloper();
    $this->actingAs($developer);
    $url = 'https://shop.laravel.backend/database-backups';

    $this->post($url.'/settings', ['enabled' => 1, 'interval_minutes' => 60])
        ->assertStatus(303)->assertSessionHas('backup_status', '已保存自动备份设置。');
    expect(BackendDatabaseBackupSetting::query()->sole()->interval_minutes)->toBe(60);

    $this->post($url)->assertStatus(303);
    BackendDatabaseBackup::query()->update(['started_at' => now()->addMinutes(30)]);
    $this->get($url.'?from='.now()->subDay()->toDateString().'&to='.now()->toDateString())
        ->assertOk()->assertSee('数据库备份');
    expect(app(DatabaseBackupManager::class)->isDue())->toBeFalse();

    $this->get($url.'?from=2027-01-02&to=2027-01-01')->assertSessionHasErrors('to');
    $this->post($url.'/settings', ['enabled' => 1, 'interval_minutes' => 43201])->assertSessionHasErrors('interval_minutes');
});

it('does not run an automatic backup while disabled and returns success when the command is not due', function () {
    $this->actingAs(databaseBackupDeveloper());
    $this->post('https://shop.laravel.backend/database-backups/settings', ['enabled' => 0, 'interval_minutes' => 10])->assertStatus(303);

    $this->artisan('heji:database-backup')->assertSuccessful()->expectsOutput('数据库备份尚未到期。');
    expect(BackendDatabaseBackup::query()->count())->toBe(0);
});

it('runs the scheduled command when the default interval is due and prevents an immediate duplicate', function () {
    $this->artisan('heji:database-backup')->assertSuccessful()->expectsOutputToContain('已创建数据库备份');
    expect(BackendDatabaseBackup::query()->where('status', BackendDatabaseBackup::COMPLETED)->count())->toBe(1);

    $this->artisan('heji:database-backup')->assertSuccessful()->expectsOutput('数据库备份尚未到期。');
    expect(BackendDatabaseBackup::query()->count())->toBe(1);
});

it('records a safe failure and requires a fresh signed confirmation to delete a backup', function () {
    app()->instance(DatabaseBackupDumper::class, new FakeDatabaseBackupDumper(fail: true));
    $developer = databaseBackupDeveloper();
    $this->actingAs($developer);
    $url = 'https://shop.laravel.backend/database-backups';

    $this->post($url)->assertSessionHasErrors('backup');
    $failed = BackendDatabaseBackup::query()->sole();
    expect($failed->status)->toBe(BackendDatabaseBackup::FAILED)
        ->and($failed->failure_message)->toBe('测试备份失败。');

    app()->instance(DatabaseBackupDumper::class, new FakeDatabaseBackupDumper);
    $this->post($url)->assertStatus(303);
    $completed = BackendDatabaseBackup::query()->where('status', BackendDatabaseBackup::COMPLETED)->sole();
    $confirm = $this->get($url.'/'.$completed->id.'/delete')->assertOk()->viewData('deleteUrl');
    $this->delete($url.'/'.$completed->id)->assertForbidden();
    $this->delete('https://shop.laravel.backend'.$confirm)->assertStatus(303);
    $this->assertModelMissing($completed);
    expect(File::exists(app(DatabaseBackupManager::class)->pathFor($completed->file_name)))->toBeFalse();
    $this->delete('https://shop.laravel.backend'.$confirm)->assertNotFound();
});

it('reverses and reapplies the backup migration with its default settings', function () {
    $migration = require database_path('common/migrations/2026_12_27_000006_create_backend_database_backups.php');
    $auditMigration = require database_path('common/migrations/2026_12_27_000007_add_backend_backup_audit.php');
    $auditMigration->down();
    $migration->down();
    expect(Schema::hasTable('backend_database_backups'))->toBeFalse()
        ->and(Schema::hasTable('backend_backup_settings'))->toBeFalse();

    $migration->up();
    $auditMigration->up();
    expect(Schema::hasTable('backend_database_backups'))->toBeTrue()
        ->and(BackendDatabaseBackupSetting::query()->sole()->interval_minutes)->toBe(1440);
});
