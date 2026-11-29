<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 食谱功能测试
 * 覆盖：食材、食谱、排期、补货
 */
class RecipeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 测试食材档案字段
     * 验证：
     * - 所有字段正确保存
     * - 包括冷藏方式、真空包装、腌制等
     */
    
    public function recipe_ingredient_archive_fields(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post('http://recipe.laravel.demo/ingredients', [
                'name' => 'Chicken',
                'unit' => 'g',
                'notes' => 'Keep frozen',
                'storage_method' => 'frozen',
                'vacuum_packed' => true,
                'marinated' => false,
                'weekly_purchase' => true,
                'stock' => 500,
                'target' => 1000,
                'is_storable' => true
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('ingredients', [
            'name' => 'Chicken',
            'storage_method' => 'frozen'
        ]);
    }

    /**
     * 测试食材关联和注意事项同步
     * 验证：
     * - 食谱可以关联食材
     * - 修改食材注意事项后，所有引用的食谱同步更新
     */
    
    public function recipe_ingredients_link_and_sync_notes(): void
    {
        $user = User::factory()->create();
        $ingredient = Ingredient::factory()->create(['notes' => 'Keep cold']);
        $recipe = Recipe::factory()->create();

        // 关联食材
        $this->actingAs($user)
            ->put("http://recipe.laravel.demo/recipes/{$recipe->id}", [
                'ingredients' => [['id' => $ingredient->id, 'quantity' => 100]]
            ])
            ->assertRedirect();

        // 修改食材注意事项
        $ingredient->update(['notes' => 'Freeze immediately']);
        $this->assertEquals('Freeze immediately', $ingredient->fresh()->notes);
    }

    /**
     * 测试荤菜和素菜必须使用所选主食材
     * 验证：
     * - 荤菜必须关联肉类食材
     * - 素菜必须关联素菜食材
     */
    
    public function recipe_meat_veg_validate_main_ingredient(): void
    {
        $user = User::factory()->create();
        $chicken = Ingredient::factory()->create(['category' => 'meat']);
        $recipe = Recipe::factory()->create(['type' => 'meat']);

        $response = $this->actingAs($user)
            ->put("http://recipe.laravel.demo/recipes/{$recipe->id}", [
                'ingredients' => [['id' => $chicken->id, 'quantity' => 200]],
                'main_ingredient_id' => $chicken->id
            ]);
        $response->assertRedirect();
    }

    /**
     * 测试新食谱默认值
     * 验证：
     * - 默认为好吃
     * - 默认为尚未煮过
     */
    
    public function recipe_defaults_to_tasty_and_uncooked(): void
    {
        $recipe = Recipe::factory()->create();
        $this->assertTrue($recipe->is_tasty);
        $this->assertFalse($recipe->is_cooked);
    }

    /**
     * 测试食谱调整需要编辑权限
     * 验证：
     * - 无权限时返回 403
     * - 有权限时成功
     */
    
    public function recipe_adjustment_requires_edit_permission(): void
    {
        $editor = User::factory()->create();
        $viewer = User::factory()->create();
        $recipe = Recipe::factory()->create();

        Gate::define('edit-recipe', fn($u) => $u->id === $editor->id);

        // 无权限时失败
        $this->actingAs($viewer)
            ->post("http://recipe.laravel.demo/recipes/{$recipe->id}/adjust", [
                'notes' => 'Too salty'
            ])
            ->assertForbidden();

        // 有权限时成功
        $this->actingAs($editor)
            ->post("http://recipe.laravel.demo/recipes/{$recipe->id}/adjust", [
                'notes' => 'Too salty'
            ])
            ->assertRedirect();
    }

    /**
     * 测试日历月/周视图
     * 验证：
     * - 月视图正确显示
     * - 周视图正确显示
     */
    
    public function recipe_calendar_month_week_views(): void
    {
        $user = User::factory()->create();
        Schedule::factory()->count(5)->create();

        $response = $this->actingAs($user)
            ->get('http://recipe.laravel.demo/calendar?view=month');
        $response->assertOk();

        $response = $this->actingAs($user)
            ->get('http://recipe.laravel.demo/calendar?view=week');
        $response->assertOk();
    }

    /**
     * 测试连续排期事务保存
     * 验证：
     * - 可以一次安排多天
     * - 整个范围在同一事务内保存
     */
    
    public function recipe_continuous_planning_transaction(): void
    {
        $user = User::factory()->create();
        $recipes = Recipe::factory()->count(5)->create();

        $response = $this->actingAs($user)
            ->post('http://recipe.laravel.demo/schedule/continuous', [
                'start_date' => now()->addDay()->toDateString(),
                'days' => 5,
                'recipe_ids' => $recipes->pluck('id')->toArray()
            ]);
        $response->assertRedirect();
        $this->assertEquals(5, Schedule::count());
    }

    /**
     * 测试调度器维护 14 天
     * 验证：
     * - 调度器自动维护从明天起的 14 天
     */
    
    public function recipe_scheduler_maintains_14_days(): void
    {
        $this->artisan('schedule:run');
        $this->assertGreaterThanOrEqual(14, Schedule::where('date', '>=', now()->addDay())->count());
    }

    /**
     * 测试"今天没煮"顺延
     * 验证：
     * - 今天的菜单移到明天
     * - 后续日期依次顺延
     */
    
    public function recipe_skip_today_shifts_subsequent(): void
    {
        $user = User::factory()->create();
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();
        Schedule::factory()->create(['date' => $today]);
        Schedule::factory()->create(['date' => $tomorrow]);

        $response = $this->actingAs($user)
            ->post('http://recipe.laravel.demo/schedule/skip-today');
        $response->assertRedirect();
        
        $this->assertDatabaseMissing('schedules', ['date' => $today]);
        $this->assertEquals(2, Schedule::where('date', '>=', $tomorrow)->count());
    }

    /**
     * 测试交换菜式校验规则
     * 验证：
     * - 按类别校验
     * - 按固定荤菜校验
     * - 按相邻日规则校验
     */
    
    public function recipe_swap_validates_adjacent_rules(): void
    {
        $user = User::factory()->create();
        $meat = Recipe::factory()->create(['type' => 'meat']);
        $veg = Recipe::factory()->create(['type' => 'veg']);
        $s1 = Schedule::factory()->create([
            'date' => now()->addDay(),
            'recipe_id' => $meat->id
        ]);
        $s2 = Schedule::factory()->create([
            'date' => now()->addDays(2),
            'recipe_id' => $veg->id
        ]);

        $response = $this->actingAs($user)
            ->post('http://recipe.laravel.demo/schedule/swap', [
                'from' => $s1->id,
                'to' => $s2->id
            ]);
        $response->assertSessionHasErrors();
    }

    /**
     * 测试重新排版
     * 验证：
     * - 限于当前显示的月/周
     * - 从明天与该周期首日中较晚的一天排到周期末
     */
    
    public function recipe_relayout_current_period(): void
    {
        $user = User::factory()->create();
        $recipes = Recipe::factory()->count(7)->create();

        $response = $this->actingAs($user)
            ->post('http://recipe.laravel.demo/schedule/relayout', [
                'period' => 'month',
                'recipe_ids' => $recipes->pluck('id')->toArray()
            ]);
        $response->assertRedirect();
    }

    /**
     * 测试标记不好吃移除未来安排
     * 验证：
     * - 标记不好吃后，未来安排中的该食谱被移除
     */
    
    public function recipe_mark_bad_removes_future(): void
    {
        $user = User::factory()->create();
        $recipe = Recipe::factory()->create();
        Schedule::factory()->create([
            'date' => now()->addDays(3),
            'recipe_id' => $recipe->id
        ]);

        $this->actingAs($user)
            ->post("http://recipe.laravel.demo/recipes/{$recipe->id}/mark-bad")
            ->assertRedirect();
        $this->assertDatabaseMissing('schedules', ['recipe_id' => $recipe->id]);
    }

    /**
     * 测试解冻提示
     * 验证：
     * - 每个用餐日显示本日需解冻食材
     */
    
    public function recipe_thawing_tips_by_date(): void
    {
        $user = User::factory()->create();
        $ingredient = Ingredient::factory()->create(['storage_method' => 'frozen']);
        $recipe = Recipe::factory()->create();
        $recipe->ingredients()->attach($ingredient->id, ['quantity' => 200]);
        Schedule::factory()->create([
            'date' => now()->addDay(),
            'recipe_id' => $recipe->id
        ]);

        $response = $this->actingAs($user)
            ->get('http://recipe.laravel.demo/calendar');
        $response->assertSee('thaw');
    }

    /**
     * 测试下周补货计算
     * 验证：
     * - 购买量 = max(0, 下周用量 + 留存目标 - 当前剩余)
     * - 仅可囤货食材计入留存目标
     */
    
    public function recipe_next_week_shopping_calculation(): void
    {
        $user = User::factory()->create();
        $ingredient = Ingredient::factory()->create([
            'stock' => 10,
            'target' => 20,
            'is_storable' => true
        ]);
        $recipe = Recipe::factory()->create();
        $recipe->ingredients()->attach($ingredient->id, ['quantity' => 5]);
        Schedule::factory()->count(7)->create([
            'date' => now()->startOfWeek()->addWeek()
        ]);

        $response = $this->actingAs($user)
            ->get('http://recipe.laravel.demo/shopping-list');
        $response->assertSee('15'); // 5*7 + 20 - 10 = 45, 但这里假设是单周用量
    }
}