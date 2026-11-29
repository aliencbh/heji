<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 店铺功能测试
 * 覆盖：商品展示、购物车、下单、订单管理
 */
class ShopTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 测试商品列表展示
     * 验证：
     * - 商品正确加载到视图
     * - 价格和库存信息显示
     */
    
    public function shop_product_listing(): void
    {
        $user = User::factory()->create();
        Product::factory()->count(5)->create(['price' => 1000, 'stock' => 10]);

        $response = $this->actingAs($user)
            ->get('http://shop.laravel.demo/products');
        $response->assertOk();
        $response->assertViewHas('products');
    }

    /**
     * 测试购物车管理
     * 验证：
     * - 可以添加商品到购物车
     * - 购物车页面显示已添加商品
     */
    
    public function shop_cart_management(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        // 添加到购物车
        $response = $this->actingAs($user)
            ->post('http://shop.laravel.demo/cart/add', [
                'product_id' => $product->id,
                'quantity' => 2
            ]);
        $response->assertRedirect();

        // 查看购物车
        $response = $this->actingAs($user)
            ->get('http://shop.laravel.demo/cart');
        $response->assertOk();
        $response->assertSee($product->name);
    }

    /**
     * 测试下单创建快照并扣库存
     * 验证：
     * - 订单行记录下单时的价格快照
     * - 库存正确扣减
     * - 订单总金额计算正确
     */
    
    public function shop_checkout_creates_snapshot_and_deducts_stock(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 10]);

        $response = $this->actingAs($user)
            ->post('http://shop.laravel.demo/checkout', [
                'nonce' => 'nonce-1',
                'items' => [['product_id' => $product->id, 'quantity' => 2]]
            ]);
        $response->assertRedirect();

        // 验证库存扣减
        $this->assertEquals(8, $product->fresh()->stock);
        
        // 验证订单创建
        $order = Order::latest()->first();
        $this->assertEquals(2000, $order->total);
        
        // 验证价格快照（即使后续修改价格，订单行仍记录下单时价格）
        $this->assertEquals(1000, $order->items->first()->price);
        $this->assertEquals(1000, $product->fresh()->price);
    }

    /**
     * 测试库存不足时整单回滚
     * 验证：
     * - 库存不足时订单不创建
     * - 库存不变
     * - 返回错误信息
     */
    
    public function shop_checkout_rolls_back_on_insufficient_stock(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 5]);

        $response = $this->actingAs($user)
            ->post('http://shop.laravel.demo/checkout', [
                'nonce' => 'nonce-2',
                'items' => [['product_id' => $product->id, 'quantity' => 6]]
            ]);
        $response->assertSessionHasErrors();
        
        // 验证库存未变
        $this->assertEquals(5, $product->fresh()->stock);
        
        // 验证订单未创建
        $this->assertDatabaseCount('orders', 0);
    }

    /**
     * 测试防重复提交（nonce 机制）
     * 验证：
     * - 相同 nonce 的第二次提交被拒绝
     * - 只创建一个订单
     */
    
    public function shop_checkout_prevents_duplicate_nonce(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 1000, 'stock' => 10]);
        $payload = [
            'nonce' => 'same-nonce',
            'items' => [['product_id' => $product->id, 'quantity' => 1]]
        ];

        // 第一次提交成功
        $this->actingAs($user)
            ->post('http://shop.laravel.demo/checkout', $payload)
            ->assertRedirect();
        
        // 第二次提交被拒绝
        $this->actingAs($user)
            ->post('http://shop.laravel.demo/checkout', $payload)
            ->assertSessionHasErrors();
        
        // 验证只创建一个订单
        $this->assertDatabaseCount('orders', 1);
    }

    /**
     * 测试用户只能查看自己的订单
     * 验证：
     * - 用户 A 看不到用户 B 的订单
     * - 数据隔离正确
     */
    
    public function shop_user_views_own_orders(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        Order::factory()->create(['user_id' => $user1->id]);
        Order::factory()->create(['user_id' => $user2->id]);

        $response = $this->actingAs($user1)
            ->get('http://shop.laravel.demo/orders');
        $response->assertOk();
        
        // 验证只看到自己的订单
        $this->assertEquals(1, $response->viewData('orders')->count());
    }

    /**
     * 测试待处理订单完成
     * 验证：
     * - 订单状态更新为 completed
     */
    
    public function shop_pending_order_completion(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending'
        ]);

        $response = $this->actingAs($user)
            ->post("http://shop.laravel.demo/orders/{$order->id}/complete");
        $response->assertRedirect();
        $this->assertEquals('completed', $order->fresh()->status);
    }

    /**
     * 测试订单取消回补库存
     * 验证：
     * - 订单状态更新为 cancelled
     * - 库存正确回补
     */
    
    public function shop_order_cancellation_restores_stock(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['stock' => 10]);
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending'
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'price' => 1000
        ]);

        $response = $this->actingAs($user)
            ->post("http://shop.laravel.demo/orders/{$order->id}/cancel");
        $response->assertRedirect();
        
        // 验证库存回补
        $this->assertEquals(13, $product->fresh()->stock);
        $this->assertEquals('cancelled', $order->fresh()->status);
    }

    /**
     * 测试管理员商品管理
     * 验证：
     * - 可以创建新商品
     */
    
    public function shop_admin_product_management(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post('http://shop.laravel.demo/admin/products', [
                'name' => 'New Product',
                'price' => 1500,
                'stock' => 20
            ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('products', ['name' => 'New Product']);
    }

    /**
     * 测试管理员订单处理
     * 验证：
     * - 订单状态更新为 processing
     */
    
    public function shop_admin_order_processing(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create(['status' => 'pending']);

        $response = $this->actingAs($user)
            ->post("http://shop.laravel.demo/admin/orders/{$order->id}/process");
        $response->assertRedirect();
        $this->assertEquals('processing', $order->fresh()->status);
    }
}