<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderLine;
use App\Models\Product;
use App\Models\User;
use App\Support\DbValues;
use Illuminate\Support\Str;

class ShopPageTest extends DatabaseTestCase
{
    public function test_shop_home_lists_only_active_products(): void
    {
        // 商城公开目录只应展示启用商品。
        $user = $this->developer();
        Product::factory()->create(['name' => 'Visible Product', 'active' => true]);
        Product::factory()->create(['name' => 'Hidden Product', 'active' => false]);

        $this->actingAs($user)->get($this->site('shop'))->assertOk()
            ->assertSee('Visible Product')->assertDontSee('Hidden Product');
    }

    public function test_product_search_is_validated_and_filters_results(): void
    {
        // 搜索必须限制长度，并且只返回匹配的商品。
        $user = $this->developer();
        Product::factory()->create(['name' => 'Green Tea']);
        Product::factory()->create(['name' => 'Red Bean']);

        $this->actingAs($user)->get($this->site('shop', '/?search=Tea'))->assertOk()
            ->assertSee('Green Tea')->assertDontSee('Red Bean');
        $this->get($this->site('shop', '/?search='.str_repeat('x', 101)))->assertSessionHasErrors('search');
    }

    public function test_cart_update_accepts_valid_quantity_and_rejects_invalid_product(): void
    {
        // 购物车数量允许 0 作为移除操作，但不能超出上限。
        $user = $this->developer();
        $product = Product::factory()->create();

        $this->actingAs($user)->post($this->site('shop', '/cart'), ['product' => $product->id, 'quantity' => 3])
            ->assertRedirect('/#basket')->assertSessionHas('cart.'.$product->id, 3);
        $this->post($this->site('shop', '/cart'), ['product' => $product->id, 'quantity' => 0])
            ->assertRedirect('/#basket')->assertSessionMissing('cart.'.$product->id);
        $this->post($this->site('shop', '/cart'), ['product' => 999999, 'quantity' => 1])
            ->assertSessionHasErrors('product');
        $this->post($this->site('shop', '/cart'), ['product' => $product->id, 'quantity' => 1000])
            ->assertSessionHasErrors('quantity');
    }

    public function test_checkout_creates_order_lines_and_decreases_inventory(): void
    {
        // 成功结账必须在一个事务中保存订单、明细和库存流水。
        $user = $this->developer();
        $product = Product::factory()->create(['stock' => 10, 'price' => 12.75]);
        $nonce = (string) Str::uuid();

        $this->actingAs($user)->withSession(['cart' => [$product->id => 3], 'checkout' => $nonce])
            ->post($this->site('shop', '/checkout'), ['nonce' => $nonce])->assertRedirect();

        $order = Order::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(DbValues::PENDING, $order->status);
        $this->assertSame('38.25', number_format((float) $order->total, 2, '.', ''));
        $this->assertDatabaseHas('order_lines', ['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 3]);
        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_checkout_rolls_back_all_inventory_changes_if_any_item_is_unavailable(): void
    {
        // 多商品结账有任一商品库存不足时，不能留下部分扣库存结果。
        $user = $this->developer();
        $first = Product::factory()->create(['stock' => 8]);
        $second = Product::factory()->create(['stock' => 1]);
        $nonce = (string) Str::uuid();

        $this->actingAs($user)->withSession(['cart' => [$first->id => 2, $second->id => 3], 'checkout' => $nonce])
            ->post($this->site('shop', '/checkout'), ['nonce' => $nonce])->assertSessionHasErrors();

        $this->assertSame(8, $first->fresh()->stock);
        $this->assertSame(1, $second->fresh()->stock);
        $this->assertDatabaseMissing('orders', ['nonce' => $nonce]);
    }

    public function test_checkout_nonce_prevents_duplicate_orders(): void
    {
        // 重试同一个 nonce 只能命中原订单，不能重复扣减库存。
        $user = $this->developer();
        $product = Product::factory()->create(['stock' => 9]);
        $nonce = (string) Str::uuid();

        $this->actingAs($user)->withSession(['cart' => [$product->id => 2], 'checkout' => $nonce])
            ->post($this->site('shop', '/checkout'), ['nonce' => $nonce])->assertRedirect();
        $this->withSession(['cart' => [$product->id => 2], 'checkout' => (string) Str::uuid()])
            ->post($this->site('shop', '/checkout'), ['nonce' => $nonce])->assertRedirect();

        $this->assertSame(1, Order::query()->where('nonce', $nonce)->count());
        $this->assertSame(7, $product->fresh()->stock);
    }

    public function test_customer_cannot_view_another_users_order(): void
    {
        // 订单详情必须校验订单所有者或站点订单查看权限。
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($other)->get($this->site('shop', '/orders/'.$order->id))->assertForbidden();
    }

    public function test_customer_can_view_own_order_details(): void
    {
        // 订单所有者可以查看订单和关联明细。
        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        $line = OrderLine::factory()->create(['order_id' => $order->id]);

        $this->actingAs($user)->get($this->site('shop', '/orders/'.$order->id))
            ->assertOk()->assertViewHas('order');
        $this->assertDatabaseHas('order_lines', ['id' => $line->id, 'order_id' => $order->id]);
    }

    public function test_cancelling_order_restores_stock_only_once(): void
    {
        // 订单取消只能执行一次，防止重复恢复库存。
        $user = $this->developer();
        $product = Product::factory()->create(['stock' => 7]);
        $order = Order::factory()->create(['user_id' => $user->id, 'status' => DbValues::PENDING]);
        OrderLine::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 3]);

        $this->actingAs($user)->post($this->site('shop', '/admin/orders/'.$order->id), ['status' => DbValues::CANCELLED])->assertRedirect();
        $this->post($this->site('shop', '/admin/orders/'.$order->id), ['status' => DbValues::CANCELLED])->assertRedirect();

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame(DbValues::CANCELLED, $order->fresh()->status);
    }

    public function test_order_status_rejects_unsupported_values(): void
    {
        // 状态只允许数据库定义的完成或取消状态。
        $user = $this->developer();
        $order = Order::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->post($this->site('shop', '/admin/orders/'.$order->id), ['status' => 'processing'])
            ->assertSessionHasErrors('status');
    }

    public function test_developer_can_open_admin_order_queue_and_regular_user_cannot(): void
    {
        // 订单管理列表必须走 orders 页面权限，不能因登录而默认开放。
        $developer = $this->developer();
        Order::factory()->create(['user_id' => $developer->id]);

        $this->actingAs($developer)->get($this->site('shop', '/admin/orders'))->assertOk();
        $this->actingAs(User::factory()->create())->get($this->site('shop', '/admin/orders'))->assertForbidden();
    }

    public function test_catalog_requires_explicit_page_permission(): void
    {
        // 非开发员没有 grants 时不能进入商品管理。
        $this->actingAs(User::factory()->create())->get($this->site('shop', '/admin/products'))->assertForbidden();
    }
}
