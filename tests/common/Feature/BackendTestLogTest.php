<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendRole;
use App\common\Models\BackendTestLog;
use App\common\Models\DatabaseAuditEntry;
use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
});

function testLogDeveloper(): User
{
    return User::factory()->create(['id' => User::DEVELOPER_ID]);
}

it('restricts every test-log operation to verified developers on the matching backend', function (SiteProfile $profile, string $module, string $other) {
    config(['heji.profile' => $profile->value]);
    $host = 'https://'.$module.'.laravel.backend';
    $url = $host.'/test-logs';
    $this->get($url)->assertRedirect($host.'/login');

    $developer = testLogDeveloper();
    $manager = User::factory()->create([
        'id' => User::MANAGER_ID,
        'manager_confirmed_at' => now(),
    ]);
    $role = BackendRole::query()->create([
        'name' => 'Test log regression members',
        'pages' => ['home'],
    ]);
    $ordinary = User::factory()->create(['backend_role_id' => $role->id]);
    $legacy = User::factory()->create([
        'backend_role_id' => $role->id,
        'is_site_admin' => true,
    ]);
    $roleAdmin = User::factory()->create([
        'backend_role_id' => $role->id,
        'is_role_admin' => true,
    ]);

    $entry = BackendTestLog::query()->create([
        'scope' => 'common',
        'status' => 'passed',
        'title' => 'Protected test log',
    ]);
    $entryUrl = $url.'/'.$entry->id;
    $payload = ['scope' => 'common', 'title' => 'Unauthorized test log', 'status' => 'passed'];

    expect(Gate::forUser($manager)->allows($module.'.roles.create'))->toBeTrue()
        ->and(Gate::forUser($roleAdmin)->allows($module.'.roles.manage'))->toBeTrue();

    foreach ([$ordinary, $legacy, $roleAdmin] as $member) {
        $this->actingAs($member)->get($host.'/')
            ->assertOk()
            ->assertDontSee('href="/test-logs"', false)
            ->assertDontSee('data-sidebar-group="developer"', false);
    }

    foreach ([$ordinary, $legacy, $roleAdmin, $manager] as $actor) {
        expect(Gate::forUser($actor)->allows($module.'.developer'))->toBeFalse();
        $this->actingAs($actor);
        $this->get($url)->assertForbidden();
        $this->get($url.'/create')->assertForbidden();
        $this->post($url, $payload)->assertForbidden();
        $this->get($entryUrl)->assertForbidden();
        $this->get($entryUrl.'/delete')->assertForbidden();
        $this->delete($entryUrl)->assertForbidden();
    }

    $this->assertDatabaseCount('backend_test_logs', 1);
    $this->assertModelExists($entry);

    $developer->forceFill(['email_verified_at' => null])->save();
    $this->actingAs($developer)->get($url)->assertRedirect();
    $developer->markEmailAsVerified();
    $page = $this->get($url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('测试日志')->assertSee('aria-current="page"', false)
        ->assertSee('公共功能')->assertSee($module.'.laravel.backend');

    if ($module === 'recipe') {
        $page->assertDontSee('recipe.laravel.frontend');
        $this->get($url.'?scope=frontend')->assertNotFound();
        $this->postJson($url, ['scope' => 'frontend', 'title' => '无效网址', 'status' => 'passed'])
            ->assertUnprocessable()->assertJsonValidationErrors('scope');
    } else {
        $page->assertSee($module.'.laravel.frontend');
        $this->get('https://'.$module.'.laravel.frontend/test-logs')->assertNotFound();
    }

    $this->get('https://'.$other.'.laravel.backend/test-logs')->assertNotFound();
    $this->get($url.'/create')->assertOk()->assertSee('name="_token"', false);
    $this->get($entryUrl)->assertOk()->assertSee('Protected test log');
    $confirmation = $host.$this->get($entryUrl.'/delete')->assertOk()->viewData('deleteUrl');

    // A genuine signed deletion URL cannot grant developer access to
    // another identity, including a confirmed manager or role administrator.
    foreach ([$ordinary, $legacy, $roleAdmin, $manager] as $actor) {
        $this->actingAs($actor)->delete($confirmation)->assertForbidden();
    }

    $this->assertDatabaseCount('backend_test_logs', 1);
    expect($entry->fresh()->title)->toBe('Protected test log')
        ->and($entry->fresh()->status)->toBe('passed');
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('validates and escapes manual entries and makes stored records read-only', function () {
    $url = 'https://shop.laravel.backend/test-logs';
    $developer = testLogDeveloper();
    $this->actingAs($developer);
    $this->postJson($url, ['scope' => ['common'], 'status' => 'unknown', 'title' => str_repeat('测', 161), 'notes' => ['invalid']])
        ->assertUnprocessable()->assertJsonValidationErrors(['scope', 'status', 'title', 'notes']);
    $this->postJson($url, ['scope' => 'common', 'title' => "title\0with-null", 'status' => 'passed'])
        ->assertUnprocessable()->assertJsonValidationErrors('title');
    $this->post($url, [
        'scope' => 'common',
        'status' => 'passed',
        'title' => '<img src=x> password=title-secret',
        'notes' => "登记备注\nBearer hidden-value",
        'summary' => ['errors' => 999],
        'report_hash' => str_repeat('a', 64),
    ])->assertStatus(303);
    $entry = BackendTestLog::query()->sole();
    $entryUrl = $url.'/'.$entry->id;
    expect($entry->summary)->toBeNull()
        ->and($entry->getAttribute('report_hash'))->toBeNull()
        ->and($entry->notes)->toContain('登记备注')->not->toContain('hidden-value');
    $this->get($entryUrl)->assertOk()
        ->assertSee('&lt;img src=x&gt;', false)
        ->assertDontSee('<img src=x>', false)
        ->assertDontSee('title-secret')
        ->assertDontSee('编辑');
    $this->get($entryUrl.'/edit')->assertNotFound();
    $this->patch($entryUrl, ['status' => 'failed'])->assertMethodNotAllowed();
    $this->put($entryUrl, ['status' => 'failed'])->assertMethodNotAllowed();
    $this->post($entryUrl, ['_method' => 'PATCH', 'status' => 'failed'])->assertMethodNotAllowed();
    $this->get($url.'/9223372036854775808')->assertNotFound();
    expect($entry->fresh()->status)->toBe('passed');
    $audit = DatabaseAuditEntry::query()->where('source_table', 'backend_test_logs')->sole();
    expect($audit->actor_id)->toBe($developer->id)
        ->and($audit->after_data)->not->toHaveKey('title')
        ->not->toHaveKey('notes')
        ->not->toHaveKey('report_hash');
});

it('paginates within the selected scope while preserving other entries', function () {
    $url = 'https://shop.laravel.backend/test-logs';
    $this->actingAs(testLogDeveloper());
    foreach (range(1, 26) as $number) {
        BackendTestLog::query()->create(['scope' => 'frontend', 'status' => 'passed', 'title' => '前台用例 '.$number]);
    }
    BackendTestLog::query()->create(['scope' => 'backend', 'status' => 'failed', 'title' => '后台账号用例']);
    BackendTestLog::query()->create(['scope' => 'common', 'status' => 'skipped', 'title' => '公共登录用例']);
    $this->get($url.'?scope=frontend')->assertOk()
        ->assertSee('前台用例 26')->assertSee('scope=frontend&amp;page=2', false)
        ->assertDontSee('后台账号用例')->assertDontSee('公共登录用例');
    $this->get($url.'?scope=frontend&page=2')->assertOk()->assertSee('前台用例 1')->assertDontSee('前台用例 26');
    $this->get($url.'?scope=backend')->assertOk()->assertSee('后台账号用例')->assertDontSee('公共登录用例');
    $this->get($url.'?scope=common')->assertOk()->assertSee('公共登录用例')->assertDontSee('后台账号用例');
    $this->get($url.'?scope[]=common')->assertNotFound();
    $this->get($url.'?scope=invalid')->assertNotFound();
});

it('deletes only with a current confirmation for the same developer, entry and profile', function () {
    $host = 'https://shop.laravel.backend';
    $url = $host.'/test-logs';
    $developer = testLogDeveloper();
    $this->actingAs($developer);
    $entry = BackendTestLog::query()->create(['scope' => 'common', 'status' => 'passed', 'title' => '要删除的用例']);
    $other = BackendTestLog::query()->create(['scope' => 'backend', 'status' => 'skipped', 'title' => '要保留的用例']);
    $entryUrl = $url.'/'.$entry->id;
    $confirmation = $host.$this->get($entryUrl.'/delete')->assertOk()->assertSee('确认删除')->viewData('deleteUrl');
    $this->delete($entryUrl)->assertForbidden();
    $this->delete(str_replace('/test-logs/'.$entry->id.'?', '/test-logs/'.$other->id.'?', $confirmation))->assertForbidden();
    $this->actingAs(User::factory()->create())->delete($confirmation)->assertForbidden();
    $this->actingAs($developer);
    config(['heji.profile' => SiteProfile::Shop->value]);
    $this->delete($confirmation)->assertForbidden();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->travel(11)->minutes();
    $this->delete($confirmation)->assertForbidden();
    $this->travelBack();
    $this->delete($confirmation)->assertStatus(303)->assertRedirect($url);
    $this->delete($confirmation)->assertNotFound();
    $this->assertModelMissing($entry);
    $this->assertModelExists($other);
    $audit = DatabaseAuditEntry::query()->where('source_table', 'backend_test_logs')->where('operation', 'DELETE')->sole();
    expect($audit->actor_id)->toBe($developer->id)->and($audit->before_data)->not->toHaveKey('title');
});

it('imports a JUnit summary in the specified site scope and deduplicates repeated reports', function () {
    $this->mock(CreateSiteAdministrator::class)->shouldReceive('assertTarget')->times(3)->andReturn(SiteProfile::ShopDev);
    $file = tempnam(sys_get_temp_dir(), 'heji-test-log-');
    try {
        file_put_contents($file, <<<'XML'
            <testsuites>
              <testsuite tests="100">
                <testsuite>
                  <testcase name="private-suite-name"/>
                  <testcase><failure>private-failure-message</failure></testcase>
                  <testcase><error/></testcase>
                  <testcase><skipped/></testcase>
                </testsuite>
              </testsuite>
            </testsuites>
            XML);
        $this->artisan('heji:test-logs:import', ['report' => $file, 'scope' => 'frontend'])->assertSuccessful();
        $this->artisan('heji:test-logs:import', ['report' => $file, 'scope' => 'frontend'])
            ->expectsOutput('This report is already recorded in the selected scope.')->assertSuccessful();
        $this->artisan('heji:test-logs:import', ['report' => $file, 'scope' => 'backend'])->assertSuccessful();
    } finally {
        unlink($file);
    }
    expect(BackendTestLog::query()->count())->toBe(2);
    $entry = BackendTestLog::query()->where('scope', 'frontend')->sole();
    expect($entry->status)->toBe('failed')
        ->and($entry->summary)->toMatchArray(['passed' => 1, 'failed' => 1, 'errors' => 1, 'skipped' => 1])
        ->and($entry->notes)->toBeNull()
        ->and($entry->getAttribute('report_hash'))->toBeString();
    $this->actingAs(testLogDeveloper())->get('https://shop.laravel.backend/test-logs/'.$entry->id)
        ->assertOk()->assertSee('用例统计')->assertDontSee('private-suite-name')->assertDontSee('private-failure-message');
});

it('rejects an unselected site, an unsupported category, and an unavailable import destination', function () {
    $args = ['report' => 'missing.xml', 'scope' => 'frontend'];
    $this->artisan('heji:test-logs:import', $args)
        ->expectsOutput('Select a site profile and check its database configuration.')->assertFailed();
    $this->mock(CreateSiteAdministrator::class)->shouldReceive('assertTarget')->times(2)->andReturn(SiteProfile::Recipe);
    $this->artisan('heji:test-logs:import', $args)->expectsOutput('The selected site does not support this scope.')->assertFailed();
    expect(BackendTestLog::query()->count())->toBe(0);
    $file = tempnam(sys_get_temp_dir(), 'heji-test-log-');
    $migration = require database_path('common/migrations/2026_12_27_000005_create_backend_test_logs.php');
    $migration->down();
    try {
        file_put_contents($file, '<testsuite><testcase/></testsuite>');
        expect(Schema::hasTable('backend_test_logs'))->toBeFalse();
        $this->artisan('heji:test-logs:import', ['report' => $file, 'scope' => 'backend'])
            ->expectsOutput('Unable to write the test log. Check the site migrations and database.')->assertFailed();
    } finally {
        unlink($file);
    }
});

it('reverses and reapplies the test-log migration with the audit partition', function () {
    $migration = require database_path('common/migrations/2026_12_27_000005_create_backend_test_logs.php');
    $migration->down();
    expect(Schema::hasTable('backend_test_logs'))->toBeFalse()->and(Schema::hasTable('heji_audit.backend_test_logs'))->toBeFalse();
    $migration->up();
    expect(Schema::hasTable('heji_audit.backend_test_logs'))->toBeTrue();
    BackendTestLog::query()->create(['scope' => 'common', 'status' => 'passed', 'title' => '迁移后登记']);
    expect(DatabaseAuditEntry::query()->where('source_table', 'backend_test_logs')->sole()->operation)->toBe('INSERT');
});
