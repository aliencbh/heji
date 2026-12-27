<?php

use App\common\Foundation\SiteProfile;
use App\common\Logging\ContainerErrorFormatter;
use App\common\Logging\ErrorMessage;
use App\common\Models\BackendErrorLog;
use App\common\Models\BackendRole;
use App\common\Models\DatabaseAuditEntry;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Monolog\Level;
use Monolog\LogRecord;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value, 'logging.container_ingest_token' => str_repeat('a', 64)]);
    $this->errorUrl = 'https://shop.laravel.backend/error-logs';
    $this->receiver = 'https://shop.laravel.backend/internal/container-errors';
});

function errorLogDeveloper(): User
{
    $role = BackendRole::query()->where('system_key', BackendRole::DEVELOPER)->sole();

    return User::factory()->create(['is_site_admin' => true, 'backend_role_id' => $role->id]);
}

function errorLogEvent(string $line, string $stream = 'stderr'): array
{
    return [
        'event_time' => '2026-12-27T11:42:09.123456Z',
        'container_id' => str_repeat('b', 64),
        'container_name' => '/error-fixture',
        'source' => $stream,
        'log' => $line,
    ];
}

it('requires a developer on the matching backend for error log CRUD and uses the separate token receiver', function (SiteProfile $profile, string $module, string $other) {
    config(['heji.profile' => $profile->value]);
    $base = 'https://'.$module.'.laravel.backend';
    $url = $base.'/error-logs';
    $this->get($url)->assertRedirect($base.'/login');
    $this->postJson($base.'/internal/container-errors', [errorLogEvent('ERROR: start')])->assertForbidden();

    $this->actingAs(User::factory()->create(['is_site_admin' => true]))->get($url)->assertForbidden();
    $this->get($url.'/create')->assertForbidden();
    $this->post($url, [])->assertForbidden();
    $this->get($url.'/1')->assertForbidden();
    $this->get($url.'/1/delete')->assertForbidden();
    $this->delete($url.'/1')->assertForbidden();

    $this->actingAs(errorLogDeveloper())->get($url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('错误日志')->assertSee('aria-current="page"', false);
    $this->get($url.'/1/edit')->assertNotFound();
    $this->patch($url.'/1', [])->assertStatus(405);
    $this->put($url.'/1', [])->assertStatus(405);
    $this->get('https://'.$other.'.laravel.backend/error-logs')->assertNotFound();
    $this->postJson('https://'.$other.'.laravel.backend/internal/container-errors', [], [
        'X-Heji-Source' => 'heji.docker', 'Authorization' => 'Bearer '.str_repeat('a', 64),
    ])->assertNotFound();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'stock'],
    'stock' => [SiteProfile::StockDev, 'stock', 'recipe'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', 'shop'],
]);

it('accepts only bounded JSON batches with HTTPS and the correctly configured site token and tag', function () {
    $auth = 'Bearer '.str_repeat('a', 64);
    $headers = ['Authorization' => $auth, 'X-Heji-Source' => 'heji.nginx'];
    $this->postJson($this->receiver, [], [...$headers, 'Authorization' => 'Bearer invalid'])->assertForbidden();
    $this->postJson(str_replace('https:', 'http:', $this->receiver), [], $headers)->assertForbidden();
    $this->postJson($this->receiver, [], ['Authorization' => $auth, 'X-Heji-Source' => 'heji.guess'])->assertUnprocessable();
    $this->post($this->receiver, [], $headers)->assertUnsupportedMediaType();
    $this->call('POST', $this->receiver, [], [], [], [
        'HTTP_AUTHORIZATION' => $auth, 'HTTP_X_HEJI_SOURCE' => 'heji.nginx', 'CONTENT_TYPE' => 'application/json',
    ], '{invalid')->assertUnprocessable();
    $this->call('POST', $this->receiver, [], [], [], [
        'HTTP_AUTHORIZATION' => $auth, 'HTTP_X_HEJI_SOURCE' => 'heji.nginx', 'CONTENT_TYPE' => 'application/json',
    ], str_repeat(' ', 12 * 1024 * 1024 + 1))->assertStatus(413);
    $this->postJson($this->receiver, ['events' => []], $headers)->assertUnprocessable();
    $this->postJson($this->receiver, array_fill(0, 20001, null), $headers)->assertUnprocessable();
    $this->postJson($this->receiver, [], $headers)->assertNoContent()->assertHeaderContains('Cache-Control', 'no-store');
    config(['logging.container_ingest_token' => null]);
    $this->postJson($this->receiver, [], $headers)->assertNotFound();
});

it('aggregates different container types, deduplicates retries and ignores informational or malformed records', function () {
    $auth = ['Authorization' => 'Bearer '.str_repeat('a', 64)];
    $php = [
        errorLogEvent('PHP Fatal error: fixture exception'),
        errorLogEvent('NOTICE: php worker started'),
        errorLogEvent('child 4 said into stderr: "'.json_encode([
            'heji_origin' => 'laravel', 'level_name' => 'error', 'message' => 'Laravel failure', 'context' => ['private-context'],
        ]).'"'),
        errorLogEvent('{"level":"info","message":"error is a word here"}'),
        [...errorLogEvent('ERROR: flawed timestamp'), 'event_time' => 'tomorrow'],
        [...errorLogEvent('ERROR: unsupported year'), 'event_time' => '0000-01-01T12:00:00Z'],
        ['log' => ['not a string']],
        null,
    ];
    $nginx = [
        errorLogEvent('2026/12/27 11:42:09 [error] upstream, request: "GET /login?api_token=query-secret HTTP/1.1"'),
        errorLogEvent('NGINX INFO: boot'),
    ];
    $pg = [
        errorLogEvent('2026-12-27 11:42:09 UTC [7] FATAL: password authentication failed'),
        errorLogEvent('2026-12-27 11:42:09 UTC [7] DETAIL: password=hidden'),
    ];
    $redis = [
        errorLogEvent('1:M 27 Dec 2026 11:42:09.123 # Redis memory warning', 'stdout'),
        errorLogEvent('1:M 27 Dec 2026 11:42:09.123 * Ready to accept connections'),
    ];
    $docker = [
        errorLogEvent('unclassified failure password=plain-secret'),
        errorLogEvent('routine stdout', 'stdout'),
    ];
    foreach (['heji.php' => $php, 'heji.nginx' => $nginx, 'heji.postgresql' => $pg, 'heji.redis' => $redis, 'heji.docker' => $docker] as $tag => $events) {
        $this->postJson($this->receiver, $events, [...$auth, 'X-Heji-Source' => $tag])->assertNoContent();
        $this->postJson($this->receiver, $events, [...$auth, 'X-Heji-Source' => $tag])->assertNoContent();
    }

    $logs = BackendErrorLog::query()->orderBy('id')->get();
    expect($logs->pluck('kind')->all())->toBe(['php', 'laravel', 'nginx', 'postgresql', 'redis', 'docker'])
        ->and($logs->pluck('level')->all())->toBe(['critical', 'error', 'error', 'critical', 'warning', 'error'])
        ->and($logs->pluck('source')->unique()->all())->toBe(['error-fixture'])
        ->and($logs[2]->message)->not->toContain('query-secret')
        ->and($logs[5]->message)->not->toContain('plain-secret')
        ->and($logs[1]->message)->toBe('Laravel failure')
        ->and($logs[0]->occurred_at->utc()->format('H:i:s.u'))->toBe('11:42:09.123456');
    expect(DatabaseAuditEntry::query()->where('source_table', 'backend_error_logs')->count())->toBe(6);
});

it('uses safe Laravel formatting for ordinary messages and database exceptions', function () {
    $formatter = new ContainerErrorFormatter;
    $ordinary = new LogRecord(new DateTimeImmutable, 'fixture', Level::Error, 'Bearer seen-token password="one\\"two"', [
        'payload' => ['context-secret'],
    ]);
    $exception = new QueryException('pgsql', 'select ?', ['binding-secret'], new RuntimeException('driver-error'));
    $database = new LogRecord(new DateTimeImmutable, 'fixture', Level::Critical, $exception->getMessage(), ['exception' => $exception]);
    $json = $formatter->format($ordinary);
    expect(json_decode($json, true, flags: JSON_THROW_ON_ERROR)['heji_origin'])->toBe('laravel')
        ->and($json)->not->toContain('seen-token', 'context-secret', 'one', 'two');
    $batch = $formatter->formatBatch([$ordinary, $database]);
    expect(substr_count($batch, "\n"))->toBe(2)
        ->and($batch)->not->toContain('binding-secret', 'driver-error')
        ->and($batch)->toContain('Laravel 数据库查询失败');
    expect(ErrorMessage::redact('Cookie: session=never; other=private'))->not->toContain('never', 'private')
        ->and(ErrorMessage::redact('postgres://login:db-secret@db:5433'))->not->toContain('db-secret');
});

it('lets developers create, read and delete records while both manual and collected logs reject updates', function () {
    $developer = errorLogDeveloper();
    $this->actingAs($developer);
    $url = $this->errorUrl;
    $this->get($url.'/create')->assertOk()->assertSee('新增错误记录')->assertSee('name="_token"', false);
    $this->postJson($url, ['level' => 'invalid', 'message' => '', 'resolved' => 'invalid'])
        ->assertUnprocessable()->assertJsonValidationErrors(['level', 'message', 'resolved']);
    $this->post($url, ['level' => 'warning', 'message' => '<img src=x> password=new-secret', 'resolved' => '1', 'kind' => 'php', 'notes' => '登记备注'])
        ->assertStatus(303);
    $manual = BackendErrorLog::query()->sole();
    $manualUrl = $url.'/'.$manual->id;
    $this->get($manualUrl)->assertOk()->assertSee('&lt;img src=x&gt;', false)->assertSee('登记备注')
        ->assertDontSee('new-secret')->assertDontSee('<img src=x>', false)->assertDontSee('编辑');
    $this->get($manualUrl.'/edit')->assertNotFound();
    $this->patch($manualUrl, ['level' => 'error', 'message' => '修正消息', 'resolved' => '0', 'notes' => '尝试更改'])
        ->assertStatus(405);
    expect($manual->fresh()->kind)->toBe('manual')
        ->and($manual->fresh()->level)->toBe('warning')
        ->and($manual->fresh()->resolved)->toBeTrue()
        ->and($manual->fresh()->notes)->toBe('登记备注');

    $this->postJson($this->receiver, [errorLogEvent('[error] collected failure')], [
        'X-Heji-Source' => 'heji.nginx', 'Authorization' => 'Bearer '.str_repeat('a', 64),
    ])->assertNoContent();
    $collected = BackendErrorLog::query()->where('kind', 'nginx')->sole();
    $this->get($url.'?kind=nginx')->assertOk()->assertSee('collected failure')->assertDontSee('登记备注');
    $this->get($url.'?kind=invalid')->assertNotFound();
    $this->get($url.'/9223372036854775808')->assertNotFound();
    $collectedUrl = $url.'/'.$collected->id;
    $this->get($collectedUrl)->assertOk()->assertDontSee('编辑');
    $this->get($collectedUrl.'/edit')->assertNotFound();
    $this->post($collectedUrl, ['_method' => 'PATCH', 'resolved' => '1', 'notes' => '尝试更改'])->assertStatus(405);
    $this->put($collectedUrl, ['message' => 'forged'])->assertStatus(405);
    expect($collected->fresh()->message)->toBe('[error] collected failure')
        ->and($collected->fresh()->level)->toBe('error')
        ->and($collected->fresh()->resolved)->toBeFalse()
        ->and($collected->fresh()->notes)->toBeNull();

    $confirm = 'https://shop.laravel.backend'.$this->get($url.'/'.$collected->id.'/delete')->assertOk()->viewData('deleteUrl');
    $this->delete($url.'/'.$collected->id)->assertForbidden();
    $this->actingAs(errorLogDeveloper())->delete($confirm)->assertForbidden();
    $this->actingAs($developer);
    $this->travel(11)->minutes();
    $this->delete($confirm)->assertForbidden();
    $this->travelBack();
    $this->delete($confirm)->assertStatus(303)->assertRedirect($url);
    $this->assertModelMissing($collected);
    $this->assertModelExists($manual);
    $deletion = DatabaseAuditEntry::query()->where('source_table', 'backend_error_logs')->where('operation', 'DELETE')->sole();
    expect($deletion->actor_id)->toBe($developer->id)->and($deletion->before_data)->not->toHaveKeys(['message', 'notes']);
});

it('makes storage failures retryable and reverses and reapplies the migration', function () {
    $migration = require database_path('common/migrations/2026_12_27_000004_create_backend_error_logs.php');
    $migration->down();
    expect(Schema::hasTable('backend_error_logs'))->toBeFalse();
    $headers = ['X-Heji-Source' => 'heji.docker', 'Authorization' => 'Bearer '.str_repeat('a', 64)];
    $this->postJson($this->receiver, [errorLogEvent('ERROR: synthetic failure')], $headers)->assertServiceUnavailable();
    $migration->up();
    $this->postJson($this->receiver, [errorLogEvent('ERROR: synthetic failure')], $headers)->assertNoContent();
    expect(DB::table('heji_audit.backend_error_logs')->count())->toBe(1);
});
