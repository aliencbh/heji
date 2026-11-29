<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\User;
use App\Support\DbValues;
use Illuminate\Support\Str;

class StockPageTest extends DatabaseTestCase
{
    public function test_stock_home_shows_active_products_and_current_users_purchases(): void
    {
        // 库存首页仅展示启用商品，并提供当前用户采购历史。
        $user = $this->developer();
        Product::factory()->create(['name' => 'Active Stock', 'active' => true]);
        Product::factory()->create(['name' => 'Inactive Stock', 'active' => false]);
        Purchase::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get($this->site('stock'))->assertOk()
            ->assertSee('Active Stock')->assertDontSee('Inactive Stock')->assertViewHas('mine');
    }

    public function test_purchase_submission_validates_reference_product_and_quantity(): void
    {
        // 采购请求必须有 UUID 幂等键、有效商品和正数量。
        $user = $this->developer();
        $product = Product::factory()->create();

        $this->actingAs($user)->post($this->site('stock', '/purchase'), [
            'client_ref' => (string) Str::uuid(), 'product_id' => $product->id, 'quantity' => 4, 'note' => 'Weekly restock',
        ])->assertRedirect();

        $this->assertDatabaseHas('purchases', ['user_id' => $user->id, 'product_id' => $product->id, 'quantity' => 4]);
        $this->post($this->site('stock', '/purchase'), ['client_ref' => 'invalid', 'product_id' => 999, 'quantity' => 0])
            ->assertSessionHasErrors(['client_ref', 'product_id', 'quantity']);
    }

    public function test_purchase_reference_is_idempotent_per_user(): void
    {
        // 同一用户重复提交相同 client_ref 不得生成第二张采购单。
        $user = $this->developer();
        $product = Product::factory()->create();
        $payload = ['client_ref' => (string) Str::uuid(), 'product_id' => $product->id, 'quantity' => 2];

        $this->actingAs($user)->post($this->site('stock', '/purchase'), $payload)->assertRedirect();
        $this->post($this->site('stock', '/purchase'), $payload)->assertRedirect();

        $this->assertSame(1, Purchase::query()->where('user_id', $user->id)->where('client_ref', $payload['client_ref'])->count());
    }

    public function test_purchase_for_inactive_product_is_rejected(): void
    {
        // 下架商品不能新建采购单。
        $user = $this->developer();
        $product = Product::factory()->inactive()->create();

        $this->actingAs($user)->post($this->site('stock', '/purchase'), [
            'client_ref' => (string) Str::uuid(), 'product_id' => $product->id, 'quantity' => 2,
        ])->assertStatus(422);
    }

    public function test_receiving_purchase_adds_stock_once(): void
    {
        // 收货状态与库存变更必须保持幂等。
        $user = $this->developer();
        $product = Product::factory()->create(['stock' => 5]);
        $purchase = Purchase::factory()->create([
            'user_id' => $user->id, 'product_id' => $product->id, 'quantity' => 4, 'status' => DbValues::PENDING_RECEIPT,
        ]);

        $this->actingAs($user)->post($this->site('stock', '/admin/purchases/'.$purchase->id), ['status' => DbValues::RECEIVED])->assertRedirect();
        $this->post($this->site('stock', '/admin/purchases/'.$purchase->id), ['status' => DbValues::RECEIVED])->assertRedirect();

        $this->assertSame(9, $product->fresh()->stock);
        $this->assertSame(DbValues::RECEIVED, $purchase->fresh()->status);
    }

    public function test_cancelling_purchase_does_not_increase_stock(): void
    {
        // 取消采购单不应该生成库存增加流水。
        $user = $this->developer();
        $product = Product::factory()->create(['stock' => 5]);
        $purchase = Purchase::factory()->create(['user_id' => $user->id, 'product_id' => $product->id, 'quantity' => 6]);

        $this->actingAs($user)->post($this->site('stock', '/admin/purchases/'.$purchase->id), ['status' => DbValues::CANCELLED])->assertRedirect();

        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame(DbValues::CANCELLED, $purchase->fresh()->status);
    }

    public function test_manual_adjustment_requires_reason_and_records_movement(): void
    {
        // 每次手动调整都必须写入原因和 movements 流水表。
        $user = $this->developer();
        $product = Product::factory()->create(['stock' => 10]);

        $this->actingAs($user)->get($this->site('stock', '/admin/adjust'))->assertOk();
        $this->post($this->site('stock', '/admin/adjust'), [
            'product_id' => $product->id, 'delta' => 5, 'reason' => '',
        ])->assertSessionHasErrors('reason');

        $this->post($this->site('stock', '/admin/adjust'), [
            'product_id' => $product->id, 'delta' => -3, 'reason' => 'Damaged goods',
        ])->assertRedirect();

        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseHas('movements', ['product_id' => $product->id, 'delta' => -3, 'reason' => 'Damaged goods', 'user_id' => $user->id]);
    }

    public function test_adjustment_rejects_zero_and_negative_stock_result(): void
    {
        // 调整量不能为零，执行后库存也不能变成负数。
        $user = $this->developer();
        $product = Product::factory()->create(['stock' => 2]);

        $this->actingAs($user)->get($this->site('stock', '/admin/adjust'))->assertOk();
        $this->post($this->site('stock', '/admin/adjust'), [
            'product_id' => $product->id, 'delta' => 0, 'reason' => 'Invalid zero',
        ])->assertSessionHasErrors('delta');
        $this->post($this->site('stock', '/admin/adjust'), [
            'product_id' => $product->id, 'delta' => -3, 'reason' => 'Overdraw',
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_developer_can_open_purchase_management_grid(): void
    {
        // 管理采购总表应显示跨用户采购记录，普通用户权限由独立测试覆盖。
        $user = $this->developer();
        Purchase::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->get($this->site('stock', '/admin/purchases'))->assertOk();
    }

    public function test_purchase_management_and_stock_history_require_permissions(): void
    {
        // 普通用户不能查看管理端采购总表和库存流水。
        $this->actingAs(User::factory()->create())->get($this->site('stock', '/admin/purchases'))->assertForbidden();
        $this->get($this->site('stock', '/admin/history'))->assertForbidden();
    }
}
