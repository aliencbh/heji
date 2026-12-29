<?php

namespace Tests\common\Browser;

use Tests\TestCase;

class BackendSidebarAriaTest extends TestCase
{
    public function test_sidebar_uses_aria_expanded_buttons_and_defaults_to_collapsed(): void
    {
        $script = file_get_contents(public_path('common/js/backend-sidebar-aria.js'));

        $this->assertStringContainsString('[aria-expanded]', $script);
        $this->assertStringContainsString(
            "setAttribute('aria-expanded', String(open))",
            $script
        );
        $this->assertStringContainsString(
            'return { workbench: false, developer: false };',
            $script
        );
        $this->assertStringContainsString(
            'heji.common.backend.sidebar.aria.v5',
            $script
        );
    }

    public function test_sidebar_persists_aria_state_and_loads_external_script(): void
    {
        $script = file_get_contents(public_path('common/js/backend-sidebar-aria.js'));
        $partial = file_get_contents(
            resource_path('views/common/backend/partials/sidebar-aria-script.blade.php')
        );

        $this->assertStringContainsString("label: '工作台'", $script);
        $this->assertStringContainsString("label: '开发者'", $script);
        $this->assertStringContainsString('aria-controls', $script);
        $this->assertMatchesRegularExpression(
            '/window\.localStorage\.setItem\(\s*STORAGE_KEY\s*,/',
            $script
        );
        $this->assertStringContainsString(
            "asset('common/js/backend-sidebar-aria.js')",
            $partial
        );
    }
}
