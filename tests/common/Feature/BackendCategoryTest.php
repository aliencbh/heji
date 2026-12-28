<?php

use App\common\Foundation\SiteProfile;
use App\common\Models\BackendCategory;
use App\common\Models\BackendRole;
use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->categoriesUrl = 'https://shop.laravel.backend/categories';

    $this->categoryRole = BackendRole::query()->create([
        'name' => 'Category regression operators',
        'pages' => ['home', 'categories.index', 'categories.create', 'categories.edit', 'categories.delete', 'categories.download'],
    ]);
    $this->categoryOperator = User::factory()->create([
        'backend_role_id' => $this->categoryRole->id,
    ]);
});

it('protects categories on each backend host and exposes the navigation only there', function (SiteProfile $profile, string $module, ?string $frontend) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/categories';

    $this->get($url)->assertRedirect('https://'.$module.'.laravel.backend/login');
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->post($url.'/download', ['operation' => 'selection'])->assertForbidden();
    $this->get($url.'/999/edit')->assertForbidden();
    $this->get($url.'/999/delete')->assertForbidden();
    $this->patch($url.'/999', ['name' => 'Other', 'active' => true])->assertForbidden();
    $this->delete($url.'/999')->assertForbidden();

    // The retired administrator flag must not confer any business access.
    $legacy = User::factory()->create(['is_site_admin' => true]);
    $this->actingAs($legacy)->get($url)->assertForbidden();
    $this->get($url.'/create')->assertForbidden();
    $this->post($url.'/download', ['operation' => 'selection'])->assertForbidden();

    $operator = $this->categoryOperator->fresh();
    expect($operator->id)->toBeGreaterThan(User::MANAGER_ID)
        ->and($operator->is_site_admin)->toBeFalse()
        ->and($operator->is_role_admin)->toBeFalse()
        ->and(Gate::forUser($this->categoryOperator)->allows($module.'.developer'))->toBeFalse()
        ->and(Gate::forUser($this->categoryOperator)->allows($module.'.roles.manage'))->toBeFalse();

    $this->actingAs($this->categoryOperator)->get($url)
        ->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('分类管理')->assertSee('aria-current="page"', false);
    $this->get($url.'/create')->assertOk()->assertSee('新增分类');

    if ($frontend !== null) {
        $this->get('https://'.$frontend.'/categories')->assertNotFound();
    }
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop', 'shop.laravel.frontend'],
    'stock' => [SiteProfile::StockDev, 'stock', 'stock.laravel.frontend'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe', null],
]);

it('creates, validates and updates categories through the normal forms', function () {
    $this->actingAs($this->categoryOperator);
    $this->from($this->categoriesUrl.'/create')
        ->post($this->categoriesUrl, ['name' => '', 'active' => 'x'])
        ->assertRedirect($this->categoriesUrl.'/create')->assertSessionHasErrors(['name', 'active']);

    $this->post($this->categoriesUrl, ['name' => '<strong>零食</strong>', 'active' => '1', 'id' => 999])
        ->assertStatus(303)->assertRedirect($this->categoriesUrl);
    $category = BackendCategory::query()->sole();
    expect($category->active)->toBeTrue()->and($category->id)->not->toBe(999);
    $this->get($this->categoriesUrl)->assertOk()
        ->assertSee('&lt;strong&gt;零食&lt;/strong&gt;', false)->assertDontSee('<strong>零食</strong>', false);
    $this->get($this->categoriesUrl.'/'.$category->id.'/edit')
        ->assertOk()->assertSee('编辑分类')->assertSee('name="_method" value="PATCH"', false)
        ->assertSee('name="_token"', false);
    $this->patch($this->categoriesUrl.'/'.$category->id, ['name' => '零食', 'active' => '0'])
        ->assertStatus(303)->assertRedirect($this->categoriesUrl);
    expect($category->fresh()->name)->toBe('零食')->and($category->fresh()->active)->toBeFalse();
    $this->get($this->categoriesUrl.'/9223372036854775808/edit')->assertNotFound();
    $this->get($this->categoriesUrl.'/999/edit')->assertNotFound();
});

it('requires an authorized unexpired confirmation before deleting the identified category', function () {
    $category = BackendCategory::query()->create(['name' => '待删除', 'active' => true]);
    $path = '/categories/'.$category->id;
    $origin = 'https://shop.laravel.backend';

    $this->actingAs($this->categoryOperator);
    $this->delete($origin.$path)->assertForbidden();
    $confirmation = $this->get($origin.$path.'/delete')->assertOk()->assertSee('确定删除分类');
    $deleteUrl = $confirmation->viewData('deleteUrl');
    expect($deleteUrl)->toStartWith($path.'?');
    $this->assertDatabaseHas('backend_categories', ['id' => $category->id]);

    // Both accounts have the delete ability. The signature must still be
    // bound to the original actor, not merely to a shared permission.
    $other = User::factory()->create(['backend_role_id' => $this->categoryRole->id]);
    expect(Gate::forUser($other)->allows('shop.backend.categories.delete'))->toBeTrue();
    $this->actingAs($other)->delete($origin.$deleteUrl)->assertForbidden();
    $this->actingAs($this->categoryOperator)->delete($origin.$deleteUrl.'&untrusted=1')->assertForbidden();

    config(['heji.profile' => SiteProfile::StockDev->value]);
    $this->delete('https://stock.laravel.backend'.$deleteUrl)->assertForbidden();
    config(['heji.profile' => SiteProfile::ShopDev->value]);
    $this->travel(11)->minutes();
    $this->delete($origin.$deleteUrl)->assertForbidden();
    $this->travelBack();

    $this->delete($origin.$deleteUrl)->assertStatus(303)->assertRedirect($this->categoriesUrl);
    $this->assertDatabaseMissing('backend_categories', ['id' => $category->id]);
});

it('paginates, jumps, sorts both ways and applies literal filters for every column', function () {
    $names = ['alpha-00', 'alpha-11', 'Beta-22', 'Beta-33', 'Beta-44', 'Beta-55', 'Beta-66', '100%_match'];
    foreach ($names as $index => $name) {
        BackendCategory::query()->create(['name' => $name, 'active' => $index % 2 === 0]);
    }

    $this->actingAs($this->categoryOperator);
    $post = fn (array $data) => $this->post($this->categoriesUrl.'/table', $data)->assertStatus(303);
    $list = fn () => $this->get($this->categoriesUrl)->assertOk()->viewData('rows');

    expect($list()->count())->toBe(5)->and($list()->total())->toBe(8);
    $post(['operation' => 'next']);
    expect($list()->currentPage())->toBe(2)->and($list()->count())->toBe(3);
    $post(['operation' => 'previous']);
    expect($list()->currentPage())->toBe(1);
    $post(['operation' => 'jump', 'page' => 2]);
    expect($list()->currentPage())->toBe(2);
    $post(['operation' => 'jump', 'page' => 99]);
    expect($list()->currentPage())->toBe(2);
    $post(['operation' => 'sort-name']);
    expect($list()->pluck('name')->all())->toBe(BackendCategory::query()->orderBy('name')->limit(5)->pluck('name')->all());
    $post(['operation' => 'sort-name']);
    expect($list()->pluck('name')->all())->toBe(BackendCategory::query()->orderByDesc('name')->limit(5)->pluck('name')->all());
    $post(['operation' => 'filter', 'name_filter' => '%_', 'per_page' => 10]);
    expect($list()->pluck('name')->all())->toBe(['100%_match'])->and($list()->perPage())->toBe(10);
    $post(['operation' => 'clear-name', 'name_filter' => str_repeat('x', 121), 'status_filter' => 'active']);
    expect($list()->pluck('name')->all())->not->toContain('100%_match')->and($list()->total())->toBe(4);
    $record = BackendCategory::query()->where('name', 'alpha-00')->sole();
    $post(['operation' => 'filter', 'id_filter' => $record->id, 'date_filter' => $record->updated_at->toDateString(), 'status_filter' => 'active']);
    expect($list()->pluck('name')->all())->toBe(['alpha-00']);
    $post(['operation' => 'clear-id', 'id_filter' => 'invalid', 'date_filter' => '2001-01-01']);
    expect($list()->total())->toBe(0);
    $post(['operation' => 'clear-date', 'date_filter' => 'not a date']);
    expect($list()->total())->toBe(8);
});

it('keeps selections across pages and hides and restores the selected rows', function () {
    $records = collect(range(1, 7))->map(fn (int $i) => BackendCategory::query()->create(['name' => '分类 '.$i, 'active' => true]));
    $this->actingAs($this->categoryOperator);
    $post = fn (array $data) => $this->post($this->categoriesUrl.'/table', $data)->assertStatus(303);
    $list = fn () => $this->get($this->categoriesUrl)->assertOk()->viewData('rows');

    $first = $records->last();
    $second = $records->first();
    $post(['operation' => 'next', 'page_ids' => $list()->pluck('id')->all(), 'selected_ids' => [$first->id]]);
    expect($list()->currentPage())->toBe(2);
    $post(['operation' => 'selected', 'page_ids' => $list()->pluck('id')->all(), 'selected_ids' => [$second->id]]);
    expect($list()->pluck('id')->all())->toBe([$first->id, $second->id]);
    $post(['operation' => 'hide']);
    expect($list()->total())->toBe(0);
    $post(['operation' => 'hidden']);
    expect($list()->pluck('id')->all())->toBe([$first->id, $second->id]);
    $post(['operation' => 'show', 'page_ids' => [$first->id, $second->id], 'selected_ids' => [$second->id]]);
    expect($list()->pluck('id')->all())->toBe([$first->id]);
    $post(['operation' => 'visible']);
    expect($list()->total())->toBe(6);
    $post(['operation' => 'selected', 'page_ids' => [$second->id], 'selected_ids' => [$second->id]]);
    expect($list()->pluck('id')->all())->toBe([$second->id]);
    $post(['operation' => 'matching']);
    expect($list()->total())->toBe(6);
    $post(['operation' => 'clear-selection']);
    $post(['operation' => 'selected']);
    expect($list()->total())->toBe(0);
});

it('exports selected visible data and column order across every page and escapes CSV formulas', function () {
    $data = collect(range(1, 7))->map(fn (int $i) => BackendCategory::query()->create([
        'name' => $i === 7 ? '=1+2, "示例"' : '分类 '.$i,
        'active' => true,
    ]));
    $hidden = BackendCategory::query()->create(['name' => '隐藏测试', 'active' => true]);
    BackendCategory::query()->create(['name' => '停用测试', 'active' => false]);
    $this->actingAs($this->categoryOperator);
    $post = fn (array $data) => $this->post($this->categoriesUrl.'/table', $data)->assertStatus(303);

    $post(['operation' => 'hide', 'page_ids' => [$hidden->id], 'selected_ids' => [$hidden->id]]);
    $post(['operation' => 'filter', 'status_filter' => 'active']);
    $post(['operation' => 'columns', 'column_order' => ['active', 'updated_at', 'name', 'id'], 'visible_columns' => ['name', 'active']]);
    $response = $this->get($this->categoriesUrl)->assertOk();
    $html = HTMLDocument::createFromString($response->getContent() ?: '', overrideEncoding: 'UTF-8');
    expect($html->querySelector('th[data-category-column="active"] + th[data-category-column="name"]'))->not->toBeNull()
        ->and($html->querySelector('th[data-category-column="id"]'))->toBeNull();

    $download = $this->post($this->categoriesUrl.'/download', ['operation' => 'selection'])
        ->assertOk()->assertDownload('categories.csv')->assertHeaderContains('Cache-Control', 'no-store');
    $csv = $download->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF")->not->toContain('隐藏测试', '停用测试');
    $lines = explode("\n", rtrim(substr($csv, 3), "\n"));
    expect($lines)->toHaveCount(8)
        ->and(str_getcsv($lines[0], escape: ''))->toBe(['状态', '分类名称'])
        ->and(str_getcsv($lines[1], escape: ''))->toBe(['启用', "'=1+2, \"示例\""]);

    $first = $data->last();
    $last = $data->first();
    $post(['operation' => 'next', 'page_ids' => [$first->id], 'selected_ids' => [$first->id]]);
    $download = $this->post($this->categoriesUrl.'/download', [
        'operation' => 'selection', 'page_ids' => [$last->id], 'selected_ids' => [$last->id],
    ])->assertOk()->streamedContent();
    expect(explode("\n", rtrim($download, "\n")))->toHaveCount(3)
        ->and($download)->toContain('分类 1', '示例')->not->toContain('分类 2');
});

it('rejects forged sort columns, malformed row IDs, and invalid display columns', function () {
    $this->actingAs($this->categoryOperator);
    $this->postJson($this->categoriesUrl.'/table', ['operation' => 'sort-name;'])
        ->assertUnprocessable()->assertJsonValidationErrors('operation');
    $this->postJson($this->categoriesUrl.'/table', ['operation' => 'hide', 'selected_ids' => ['broken']])
        ->assertUnprocessable()->assertJsonValidationErrors('selected_ids.0');
    $this->postJson($this->categoriesUrl.'/table', ['operation' => 'columns', 'column_order' => ['id', 'id', 'active', 'updated_at']])
        ->assertUnprocessable()->assertJsonValidationErrors(['column_order.0', 'visible_columns']);
    $this->postJson($this->categoriesUrl.'/table', ['operation' => 'filter', 'date_filter' => '2026-02-30', 'per_page' => 500])
        ->assertUnprocessable()->assertJsonValidationErrors(['date_filter', 'per_page']);
});

it('can roll back and reapply the common category migration', function () {
    $migration = require database_path('common/migrations/2026_12_27_000001_create_backend_categories_table.php');
    expect(Schema::hasTable('backend_categories'))->toBeTrue();
    $migration->down();
    expect(Schema::hasTable('backend_categories'))->toBeFalse();
    $migration->up();
    expect(Schema::hasColumns('backend_categories', ['id', 'name', 'active', 'created_at', 'updated_at']))->toBeTrue();
});

it('enforces read-only category permissions and immediately rejects revoked grants on each backend', function (SiteProfile $profile, string $module) {
    config(['heji.profile' => $profile->value]);
    $url = 'https://'.$module.'.laravel.backend/categories';
    $category = BackendCategory::query()->create(['name' => '只读分类', 'active' => true]);
    $path = $url.'/'.$category->id;

    $role = BackendRole::query()->create([
        'name' => 'Category regression readers',
        'pages' => ['home', 'categories.index'],
    ]);
    $reader = User::factory()->create(['backend_role_id' => $role->id]);

    $this->actingAs($reader)->get($url)->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store')
        ->assertSee('只读分类');
    $this->post($url.'/table', ['operation' => 'filter', 'name_filter' => '只读'])->assertStatus(303);
    $this->get($url.'/create')->assertForbidden();
    $this->postJson($url, ['name' => '越权新增', 'active' => true])->assertForbidden();
    $this->get($path.'/edit')->assertForbidden();
    $this->patchJson($path, ['name' => '越权修改', 'active' => false])->assertForbidden();
    $this->get($path.'/delete')->assertForbidden();
    $this->deleteJson($path)->assertForbidden();
    $this->postJson($url.'/download', ['operation' => 'selection'])->assertForbidden();

    $this->assertDatabaseCount('backend_categories', 1);
    expect($category->fresh()->name)->toBe('只读分类')
        ->and($category->fresh()->active)->toBeTrue();

    // A grant without the required category index ability is not effective.
    $role->update(['pages' => ['home', 'categories.create', 'categories.edit', 'categories.delete', 'categories.download']]);
    $this->get($url)->assertForbidden();
    $this->postJson($url.'/table', ['operation' => 'filter'])->assertForbidden();
    $this->postJson($url, ['name' => '越权新增', 'active' => true])->assertForbidden();
    $this->patchJson($path, ['name' => '越权修改', 'active' => false])->assertForbidden();
    $this->get($path.'/delete')->assertForbidden();
    $this->deleteJson($path)->assertForbidden();
    $this->postJson($url.'/download', ['operation' => 'selection'])->assertForbidden();

    $this->assertDatabaseCount('backend_categories', 1);
    expect($category->fresh()->name)->toBe('只读分类')
        ->and($category->fresh()->active)->toBeTrue();
})->with([
    'shop' => [SiteProfile::ShopDev, 'shop'],
    'stock' => [SiteProfile::StockDev, 'stock'],
    'recipe' => [SiteProfile::RecipeDev, 'recipe'],
]);
