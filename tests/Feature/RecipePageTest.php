<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\User;
use App\Support\DbValues;
use Illuminate\Support\Facades\DB;

class RecipePageTest extends DatabaseTestCase
{
    private function resetCalendarSettings(): void
    {
        // 测试使用现有设置记录，避免违反 settings.key 唯一约束。
        DB::table('settings')->updateOrInsert(['key' => 'first_day'], ['value' => '1']);
        DB::table('settings')->updateOrInsert(['key' => 'weekend'], ['value' => '[6,7]']);
    }

    public function test_calendar_month_and_week_views_render(): void
    {
        // 月视图与周视图都应返回日历页面及正确模式。
        $this->resetCalendarSettings();
        $user = $this->developer();

        $this->actingAs($user)->get($this->site('recipe', '/admin/calendar'))->assertOk()->assertViewHas('mode', 'month');
        $this->get($this->site('recipe', '/admin/calendar?view=week'))->assertOk()->assertViewHas('mode', 'week');
    }

    public function test_calendar_rejects_invalid_date_and_view(): void
    {
        // 日期和视图模式均使用严格验证。
        $this->resetCalendarSettings();
        $this->actingAs($this->developer())->get($this->site('recipe', '/admin/calendar?date=not-a-date'))
            ->assertSessionHasErrors('date');
        $this->get($this->site('recipe', '/admin/calendar?view=year'))->assertSessionHasErrors('view');
    }

    public function test_ingredient_and_recipe_catalog_pages_render(): void
    {
        // 菜谱站点目录数据分别来自 ingredients 与 recipes。
        $this->resetCalendarSettings();
        $user = $this->developer();
        Ingredient::factory()->create();
        Recipe::factory()->create();

        $this->actingAs($user)->get($this->site('recipe', '/admin/ingredients'))->assertOk();
        $this->get($this->site('recipe', '/admin/recipes'))->assertOk();
    }

    public function test_ingredient_create_persists_schema_fields_and_rejects_invalid_storage(): void
    {
        // 食材字段必须使用 schema.sql 的 storage、reserve、remaining 等字段名。
        $this->actingAs($this->developer())->post($this->site('recipe', '/admin/ingredients'), [
            'name' => 'Chicken Breast', 'unit' => '克', 'storage' => DbValues::FROZEN,
            'reserve' => '1.500', 'remaining' => '2.000', 'weekly' => 1, 'storable' => 1,
            'marinate' => 0, 'vacuum' => 1, 'notes' => 'Keep frozen',
        ])->assertRedirect();

        $this->assertDatabaseHas('ingredients', ['name' => 'Chicken Breast', 'storage' => DbValues::FROZEN]);
        $this->post($this->site('recipe', '/admin/ingredients'), ['name' => '', 'unit' => '', 'storage' => 'freezer'])
            ->assertSessionHasErrors(['name', 'unit', 'storage']);
    }

    public function test_recipe_create_validates_kind_family_and_ingredient_amounts(): void
    {
        // 荤菜或素菜的主食材必须与 family 一致，数量必须为正数。
        $user = $this->developer();
        $ingredient = Ingredient::factory()->create(['name' => config('heji.meats')[0]]);
        $this->actingAs($user)->post($this->site('recipe', '/admin/recipes'), [
            'name' => 'Feature Test Recipe', 'kind' => DbValues::MEAT, 'family' => $ingredient->name,
            'method' => 'Cook thoroughly.', 'adjustment' => '', 'tasty' => 1, 'cooked' => 0,
            'amount' => [$ingredient->id => '200.000'],
        ])->assertRedirect();

        $this->assertDatabaseHas('recipes', ['name' => 'Feature Test Recipe', 'kind' => DbValues::MEAT]);
        $this->assertDatabaseHas('recipe_items', ['ingredient_id' => $ingredient->id, 'quantity' => '200.000']);
    }

    public function test_recipe_detail_and_adjustment_are_available(): void
    {
        // 食谱详情显示关联食材，调整内容应保存到 recipes.adjustment。
        $user = $this->developer();
        $ingredient = Ingredient::factory()->create();
        $recipe = Recipe::factory()->create();
        RecipeItem::factory()->create(['recipe_id' => $recipe->id, 'ingredient_id' => $ingredient->id]);

        $this->actingAs($user)->get($this->site('recipe', '/admin/dish/'.$recipe->id))->assertOk()->assertViewHas('recipe');
        $this->patch($this->site('recipe', '/admin/dish/'.$recipe->id.'/adjustment'), ['adjustment' => 'Reduce salt'])
            ->assertRedirect();
        $this->assertSame('Reduce salt', $recipe->fresh()->adjustment);
    }

    public function test_marking_recipe_not_tasty_removes_future_meals(): void
    {
        // 不好吃的食谱不能继续保留在今天及未来的菜单中。
        $this->resetCalendarSettings();
        $user = $this->developer();
        $recipe = Recipe::factory()->create();
        $day = now()->addDays(3)->toDateString();
        DB::table('meal_days')->insert(['day' => $day]);
        DB::table('meals')->insert(['day' => $day, 'slot' => $recipe->kind, 'recipe_id' => $recipe->id]);

        $this->actingAs($user)->post($this->site('recipe', '/admin/dish/'.$recipe->id), ['tasty' => 0])->assertRedirect();
        $this->assertDatabaseMissing('meals', ['day' => $day, 'recipe_id' => $recipe->id]);
    }

    public function test_calendar_generation_rejects_past_dates_and_invalid_lengths(): void
    {
        // 自动排期只能从明天或未来开始，天数必须为正整数。
        $this->resetCalendarSettings();
        $user = $this->developer();

        $this->actingAs($user)->post($this->site('recipe', '/admin/calendar/generate'), [
            'day' => now()->subDay()->toDateString(), 'length' => 7,
        ])->assertSessionHasErrors('day');
        $this->post($this->site('recipe', '/admin/calendar/generate'), [
            'day' => now()->addDay()->toDateString(), 'length' => 0,
        ])->assertSessionHasErrors('length');
    }

    public function test_restock_page_and_remaining_quantity_update(): void
    {
        // 补货页面按下周用量计算，剩余库存更新必须限制在现有食材上。
        $this->resetCalendarSettings();
        $user = $this->developer();
        $ingredient = Ingredient::factory()->create(['remaining' => '1.000']);

        $this->actingAs($user)->get($this->site('recipe', '/admin/restock'))->assertOk();
        $this->post($this->site('recipe', '/admin/restock'), [
            'id' => $ingredient->id, 'remaining' => '8.250',
        ])->assertRedirect();
        $this->assertSame('8.250', $ingredient->fresh()->remaining);

        $this->post($this->site('recipe', '/admin/restock'), [
            'id' => 999999, 'remaining' => '-1',
        ])->assertSessionHasErrors(['id', 'remaining']);
    }

    public function test_recipe_catalog_is_forbidden_without_page_grant(): void
    {
        // 非开发员必须拥有 recipes 页面 grant 才能读取菜谱目录。
        $this->actingAs(User::factory()->create())->get($this->site('recipe', '/admin/recipes'))->assertForbidden();
    }
}
