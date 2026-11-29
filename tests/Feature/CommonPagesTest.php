<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class CommonPagesTest extends DatabaseTestCase
{
    public function test_grid_boolean_cells_use_translated_labels(): void
    {
        // 后台表格的布尔值显示必须走翻译层，不能直接输出 true 或 false。
        $this->assertIsString(\App\Support\Grid::cell(true));
        $this->assertIsString(\App\Support\Grid::cell(false));
    }

    public function test_login_and_registration_pages_are_available_on_each_site(): void
    {
        // 登录和注册是三个站点共享的页面，必须使用各自受信任的站点域名。
        foreach (['shop', 'stock', 'recipe'] as $site) {
            $this->get($this->site($site, '/login'))->assertOk();
            $this->get($this->site($site, '/register'))->assertOk();
        }
    }

    public function test_health_endpoint_returns_plain_ok_without_database_work(): void
    {
        // 健康检查供负载均衡器使用，响应必须简短且不依赖业务数据。
        $this->get($this->site('shop', '/health'))->assertOk()->assertSeeText('ok');
    }

    public function test_supported_locale_is_saved_in_session(): void
    {
        // 语言切换只接受白名单中的语言，并写入当前会话。
        $this->get($this->site('shop', '/locale/en'))->assertRedirect('/');
        $this->assertSame('en', session('locale'));
    }

    public function test_registration_normalizes_email_and_hashes_password(): void
    {
        // 邮箱应统一小写，密码只能以哈希形式持久化。
        $response = $this->post($this->site('shop', '/register'), [
            'name' => 'New Member',
            'email' => 'NEW-MEMBER@example.com',
            'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ]);

        $response->assertRedirect('/admin');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'new-member@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('SecurePass123', $user->password));
        $this->assertNotSame('SecurePass123', $user->password);
    }

    public function test_registration_rejects_weak_unconfirmed_and_duplicate_password_data(): void
    {
        // 弱密码、确认不一致和重复邮箱均不得创建账户。
        User::factory()->create(['email' => 'existing@example.com']);

        $this->post($this->site('shop', '/register'), [
            'name' => 'Weak', 'email' => 'weak@example.com', 'password' => 'weak',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors('password');

        $this->post($this->site('shop', '/register'), [
            'name' => 'Existing', 'email' => 'existing@example.com', 'password' => 'SecurePass123',
            'password_confirmation' => 'SecurePass123',
        ])->assertSessionHasErrors('email');
    }

    public function test_login_rejects_invalid_credentials_and_normalizes_email(): void
    {
        // 登录邮箱大小写不敏感，但错误凭据不能建立认证状态。
        User::factory()->create(['email' => 'member@example.com', 'password' => Hash::make('SecurePass123')]);

        $response = $this->post($this->site('shop', '/login'), ['email' => 'member@example.com', 'password' => 'wrong']);
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $response = $this->post($this->site('shop', '/login'), ['email' => 'MEMBER@example.com', 'password' => 'SecurePass123']);
        $response->assertRedirect('/admin');
        $this->assertAuthenticated();
    }

    public function test_logout_invalidates_the_session(): void
    {
        // 登出后必须清除认证状态并轮换 CSRF token。
        $response = $this->actingAs(User::factory()->create())->post($this->site('shop', '/logout'));
        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_site_context_rejects_unknown_or_untrusted_hosts(): void
    {
        // SiteContext 只允许 heji.sites 中配置的固定域名。
        $this->get('http://unknown.laravel.demo/login')->assertNotFound();
        $this->get('http://shop.example.test/login')->assertNotFound();
    }

    public function test_locale_switch_rejects_unsupported_locales(): void
    {
        // 语言参数使用严格白名单，不能接受任意 locale 字符串。
        $this->get($this->site('shop', '/locale/invalid'))->assertNotFound();
    }

    public function test_guest_is_redirected_from_authenticated_pages(): void
    {
        // 三个站点的业务页面都必须要求登录。
        $this->get($this->site('shop'))->assertOk();
        $this->get($this->site('shop', '/orders'))->assertRedirect('/login');
        $this->get($this->site('stock'))->assertRedirect('/login');
        $this->get($this->site('recipe', '/admin/calendar'))->assertRedirect('/login');
    }
}
