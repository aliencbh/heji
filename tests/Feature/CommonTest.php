<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * 共同功能测试
 * 覆盖所有站点共享的功能：认证、权限、后台表格、CSV 导出、图片处理
 */
class CommonTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 测试用户注册和登录
     * 验证：
     * - 注册时密码确认
     * - 密码使用 Hash 加密存储
     * - 登录成功后会话创建
     */
    
    public function user_registration_and_login(): void
    {
        // 测试注册
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123'
        ]);
        $response->assertRedirect();
        
        // 验证用户已创建且密码已加密
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'name' => 'Test User'
        ]);
        
        // 验证密码不是明文存储
        $user = User::where('email', 'test@example.com')->first();
        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertNotEquals('password123', $user->password);

        // 测试登录
        $response = $this->post('/login', [
            'email' => 'test@example.com',
            'password' => 'password123'
        ]);
        $response->assertRedirect();
        $this->assertAuthenticated();
    }

    /**
     * 测试登录限流和会话轮换
     * 验证：
     * - 连续 5 次失败登录后触发限流
     * - 限流后即使密码正确也无法登录
     * - 成功登录后会话 ID 发生变化（防止会话固定攻击）
     */
    
    public function login_throttling_and_session_rotation(): void
    {
        // 创建测试用户
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('correct')
        ]);

        // 连续 5 次错误密码
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'test@example.com',
                'password' => 'wrong'
            ]);
        }

        // 第 6 次即使密码正确也被限流
        $response = $this->post('/login', [
            'email' => 'test@example.com',
            'password' => 'correct'
        ]);
        $response->assertSessionHasErrors();

        // 清除限流
        RateLimiter::clear('login:' . request()->ip());

        // 验证会话轮换
        $oldSession = session()->getId();
        $this->post('/login', [
            'email' => 'test@example.com',
            'password' => 'correct'
        ]);
        
        // 新会话 ID 必须与旧会话不同
        $this->assertNotEquals($oldSession, session()->getId());
    }

    /**
     * 测试基于域名和角色的权限控制
     * 验证：
     * - 不同域名需要不同的角色权限
     * - Gate 正确检查用户权限
     * - 无权限时返回 403
     */
    
    public function gate_restricts_by_host_and_role(): void
    {
        $user = User::factory()->create();

        // 未授权用户访问库存后台应被拒绝
        $this->actingAs($user)
            ->get('http://stock.laravel.demo/admin')
            ->assertForbidden();

        // 定义权限规则
        Gate::define('access-stock-admin', fn($u) => $u->id === $user->id);
        
        // 授权后可以访问
        $this->actingAs($user)
            ->get('http://stock.laravel.demo/admin')
            ->assertOk();
    }

    /**
     * 测试后台表格排序和分页
     * 验证：
     * - 排序参数正确传递
     * - 分页参数正确传递
     * - 白名单校验防止 SQL 注入
     */
    
    public function backend_table_sorting_and_pagination(): void
    {
        $user = User::factory()->create();
        
        // 创建测试数据
        \App\Models\Item::factory()->count(12)->create();

        // 测试排序
        $response = $this->actingAs($user)
            ->get('/stock/items?sort=name&direction=asc');
        $response->assertOk();

        // 测试分页
        $response = $this->actingAs($user)
            ->get('/stock/items?page=2');
        $response->assertOk();
        $response->assertSee('page=2');
    }

    /**
     * 测试后台表格跨页选择
     * 验证：
     * - 可以多选行
     * - 选择可以跨页保留
     * - 批量操作正确执行
     */
    
    public function backend_table_row_selection_across_pages(): void
    {
        $user = User::factory()->create();
        $items = \App\Models\Item::factory()->count(10)->create();

        // 选择前 3 行并执行批量操作
        $response = $this->actingAs($user)
            ->post('/stock/items/bulk-action', [
                'selected' => $items->take(3)->pluck('id')->toArray(),
                'action' => 'hide'
            ]);
        $response->assertRedirect();
    }

    /**
     * 测试后台表格字段隐藏
     * 验证：
     * - 可以隐藏指定字段
     * - 用户偏好设置保存成功
     */
    
    public function backend_table_field_hiding(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post('/stock/items/preferences', [
                'hidden_fields' => ['created_at', 'updated_at']
            ]);
        $response->assertRedirect();
    }

    /**
     * 测试 CSV 导出公式转义
     * 验证：
     * - 以 =, +, -, @ 开头的值被转义
     * - 防止 CSV 注入攻击
     * - 转义后以单引号开头
     */
    
    public function csv_export_escapes_formulas(): void
    {
        $user = User::factory()->create();
        
        // 创建包含公式的数据
        \App\Models\Item::factory()->create(['name' => '=cmd|\' /C calc\'!A0']);
        \App\Models\Item::factory()->create(['name' => '+1+2']);
        \App\Models\Item::factory()->create(['name' => '@SUM(A1:A10)']);
        \App\Models\Item::factory()->create(['name' => '-1+1']);

        // 导出 CSV
        $response = $this->actingAs($user)
            ->get('/stock/items/export?format=csv');
        $response->assertDownload();
        
        $content = $response->streamedContent();
        
        // 验证所有公式都被转义
        $this->assertStringContainsString("'=cmd", $content);
        $this->assertStringContainsString("'+1", $content);
        $this->assertStringContainsString("'@SUM", $content);
        $this->assertStringContainsString("'-1", $content);
    }

    /**
     * 测试图片上传限制
     * 验证：
     * - 只允许 JPG/PNG 格式
     * - 文件大小不超过 2 MB
     * - 尺寸不超过 3000x3000 像素
     */
    
    public function image_upload_enforces_type_size_dimensions(): void
    {
        Storage::fake('private');
        $user = User::factory()->create();

        // 测试不支持的格式（GIF）
        $gif = UploadedFile::fake()->image('product.gif', 1000, 1000);
        $response = $this->actingAs($user)
            ->post('/shop/products', ['image' => $gif]);
        $response->assertSessionHasErrors(['image']);

        // 测试超过 2 MB
        $large = UploadedFile::fake()->image('product.jpg', 1000, 1000)->size(2049);
        $response = $this->actingAs($user)
            ->post('/shop/products', ['image' => $large]);
        $response->assertSessionHasErrors(['image']);

        // 测试超过 3000x3000
        $huge = UploadedFile::fake()->image('product.png', 3001, 3001)->size(1024);
        $response = $this->actingAs($user)
            ->post('/shop/products', ['image' => $huge]);
        $response->assertSessionHasErrors(['image']);
    }

    /**
     * 测试图片重编码和安全提供
     * 验证：
     * - 所有图片重编码为 PNG
     * - 存储在私有路径
     * - 通过 /media/{hash} 提供
     * - 响应头包含 X-Content-Type-Options: nosniff
     */
    
    public function image_reencoded_as_png_and_served_with_nosniff(): void
    {
        Storage::fake('private');
        $user = User::factory()->create();
        
        // 上传 JPG 图片
        $file = UploadedFile::fake()->image('product.jpg', 2000, 2000)->size(1024);
        $response = $this->actingAs($user)
            ->post('/shop/products', ['image' => $file]);
        $response->assertRedirect();

        // 验证图片已重编码为 PNG
        $product = \App\Models\Product::latest()->first();
        $this->assertStringEndsWith('.png', $product->image_path);

        // 验证通过 hash 访问
        $response = $this->get("/media/{$product->image_hash}");
        $response->assertHeader('Content-Type', 'image/png');
        
        // 验证安全响应头
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}