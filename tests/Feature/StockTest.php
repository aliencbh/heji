<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 库存功能测试
 * 覆盖：采购、收货、调整、外键保护
 */
class StockTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 测试员工提交采购申请
     * 验证：
     * - 采购记录正确创建
     * - 关联到提交用户
     */
    
    public function stock_employee_submits_purchase(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create();

        $response = $this->actingAs($user)
            ->post('http://stock.laravel.demo/purchases', [
                'item_id' => $item->id,
                'quantity' => 10
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('purchases', [
            'item_id' => $item->id,
            'quantity' => 10,
            'user_id' => $user->id
        ]);
    }

    /**
     * 测试员工只能查看自己的采购单
     * 验证：
     * - 数据隔离正确
     */
    
    public function stock_employee_views_own_purchases(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        Purchase::factory()->create(['user_id' => $user1->id]);
        Purchase::factory()->create(['user_id' => $user2->id]);

        $response = $this->actingAs($user1)
            ->get('http://stock.laravel.demo/purchases');
        $response->assertOk();
        $this->assertEquals(1, $response->viewData('purchases')->count());
    }

    /**
     * 测试管理员物品管理
     * 验证：
     * - 可以创建新物品
     */
    
    public function stock_admin_item_management(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post('http://stock.laravel.demo/admin/items', [
                'name' => 'New Item',
                'unit' => 'kg',
                'stock' => 50
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('items', ['name' => 'New Item']);
    }

    /**
     * 测试收货增加库存
     * 验证：
     * - 库存正确增加
     * - 采购状态更新为 received
     */
    
    public function stock_receiving_increases_inventory(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create(['stock' => 10]);
        $purchase = Purchase::factory()->create([
            'item_id' => $item->id,
            'quantity' => 5,
            'status' => 'approved'
        ]);

        $response = $this->actingAs($user)
            ->post("http://stock.laravel.demo/purchases/{$purchase->id}/receive");
        $response->assertRedirect();
        $this->assertEquals(15, $item->fresh()->stock);
        $this->assertEquals('received', $purchase->fresh()->status);
    }

    /**
     * 测试防重复收货
     * 验证：
     * - 相同采购单第二次收货被拒绝
     * - 库存不重复增加
     */
    
    public function stock_receiving_prevents_duplicates(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create(['stock' => 10]);
        $purchase = Purchase::factory()->create([
            'item_id' => $item->id,
            'quantity' => 5,
            'status' => 'approved'
        ]);

        // 第一次收货
        $this->actingAs($user)
            ->post("http://stock.laravel.demo/purchases/{$purchase->id}/receive");
        
        // 第二次收货被拒绝
        $this->actingAs($user)
            ->post("http://stock.laravel.demo/purchases/{$purchase->id}/receive")
            ->assertSessionHasErrors();
        
        // 验证库存只增加一次
        $this->assertEquals(15, $item->fresh()->stock);
    }

    /**
     * 测试手工调整必须记录原因
     * 验证：
     * - 无原因时返回错误
     * - 有原因时调整成功
     * - 调整记录保存到流水表
     */
    
    public function stock_manual_adjustment_requires_reason(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create(['stock' => 10]);

        // 无原因时失败
        $response = $this->actingAs($user)
            ->post("http://stock.laravel.demo/items/{$item->id}/adjust", [
                'quantity' => 5,
                'reason' => ''
            ]);
        $response->assertSessionHasErrors(['reason']);

        // 有原因时成功
        $response = $this->actingAs($user)
            ->post("http://stock.laravel.demo/items/{$item->id}/adjust", [
                'quantity' => 5,
                'reason' => 'Damaged'
            ]);
        $response->assertRedirect();
        $this->assertEquals(15, $item->fresh()->stock);
        
        // 验证调整记录
        $this->assertDatabaseHas('inventory_adjustments', [
            'item_id' => $item->id,
            'reason' => 'Damaged'
        ]);
    }

    /**
     * 测试物品被引用后保留历史关联
     * 验证：
     * - 修改物品名称后，历史采购单仍可关联
     */
    
    public function stock_item_referenced_preserves_history(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create(['name' => 'Original Name']);
        Purchase::factory()->create(['item_id' => $item->id]);

        // 修改物品名称
        $item->update(['name' => 'Updated Name']);
        $this->assertEquals('Updated Name', $item->fresh()->name);
        
        // 验证历史采购单仍可关联
        $this->assertDatabaseHas('purchases', ['item_id' => $item->id]);
    }

    /**
     * 测试外键保护删除
     * 验证：
     * - 被引用的物品无法删除
     * - 返回错误提示
     */
    
    public function stock_item_deletion_protected_by_foreign_keys(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create();
        Purchase::factory()->create(['item_id' => $item->id]);

        $response = $this->actingAs($user)
            ->delete("http://stock.laravel.demo/items/{$item->id}");
        $response->assertSessionHasErrors();
        
        // 验证物品未被删除
        $this->assertDatabaseHas('items', ['id' => $item->id]);
    }

    /**
     * 测试库存流水查看
     * 验证：
     * - 流水记录正确加载
     */
    
    public function stock_inventory_flow_view(): void
    {
        $user = User::factory()->create();
        $item = Item::factory()->create();
        Purchase::factory()->create([
            'item_id' => $item->id,
            'quantity' => 10,
            'status' => 'received'
        ]);

        $response = $this->actingAs($user)
            ->get("http://stock.laravel.demo/items/{$item->id}/flow");
        $response->assertOk();
        $response->assertViewHas('flow');
    }
}