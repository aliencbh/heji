<?php

namespace App\common\Services;

use Closure;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Routing\ViewController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class BackendPages
{
    private const DEVELOPER_ONLY_PAGES = [
        'roles',
        'database-audit',
        'error-logs',
        'test-logs',
        'database-backups',
        'server-status',
    ];

    private const PAGE_LABELS = [
        'home' => '后台首页',
        'categories' => '分类管理',
    ];

    private const ACTION_LABELS = [
        'index' => '查看',
        'view' => '查看',
        'show' => '查看',
        'table' => '查看',
        'create' => '新增',
        'store' => '新增',
        'edit' => '修改',
        'update' => '修改',
        'delete' => '删除',
        'settings.update' => '修改设置',
        'membership' => '分配角色',
        'confirm-deletion' => '删除',
        'destroy' => '删除',
        'download' => '下载',
        'network-test' => '网络测试',
    ];

    public const GROUPS = [
        ViewController::class => [
            'home' => '后台首页',
        ],
    ];

    /** @return array<class-string, array<string, string>> */
    public static function groups(): array
    {
        $groups = self::GROUPS;

        foreach (Route::getRoutes() as $route) {
            $permission = self::permissionFromRoute($route);
            if ($permission === null) {
                continue;
            }

            $controller = self::controllerFor($route);
            $groups[$controller] ??= [];
            $groups[$controller][$permission] ??= self::labelFor($permission);
        }

        return $groups;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_merge(...array_values(self::groups()));
    }

    /** @return array<string, array{label: string, controller: class-string, actions: array<string, string>}> */
    public static function pages(): array
    {
        $pages = [];

        foreach (self::groups() as $controller => $permissions) {
            foreach ($permissions as $permission => $label) {
                $page = str_contains($permission, '.') ? Str::before($permission, '.') : $permission;
                $action = str_contains($permission, '.') ? Str::after($permission, '.') : 'index';
                $pages[$page] ??= [
                    'label' => self::PAGE_LABELS[$page] ?? '其他页面',
                    'controller' => $controller,
                    'actions' => [],
                ];
                $pages[$page]['actions'][$permission] ??= self::ACTION_LABELS[$action] ?? '其他操作';
            }
        }

        return $pages;
    }

    private static function permissionFromRoute(RouteDefinition $route): ?string
    {
        $permission = null;

        foreach ($route->gatherMiddleware() as $entry) {
            if (! is_string($entry)) {
                continue;
            }

            // Privileged management routes must never become assignable
            // permissions, regardless of the order of their middleware.
            if (preg_match('/^can:(shop|stock|recipe)\.(developer|roles\.(manage|create|administrator|own|view|delete|permissions|membership))(?:,.*)?$/', $entry) === 1) {
                return null;
            }

            if ($permission === null
                && preg_match('/^can:(shop|stock|recipe)\.backend\.(.+)$/', $entry, $matches) === 1) {
                $permission = $matches[2];
            }
        }

        // Only explicit backend abilities are assignable. A route name alone
        // does not grant a permission. Reserve developer page namespaces too.
        if ($permission === null
            || in_array(Str::before($permission, '.'), self::DEVELOPER_ONLY_PAGES, true)) {
            return null;
        }

        return $permission;
    }

    private static function controllerFor(RouteDefinition $route): string
    {
        $controller = $route->getAction('controller');

        if ($controller instanceof Closure) {
            return ViewController::class;
        }

        if (is_array($controller) && isset($controller[0]) && is_string($controller[0])) {
            return $controller[0];
        }

        if (is_string($controller)) {
            return Str::before($controller, '@') ?: ViewController::class;
        }

        if (is_object($controller)) {
            return $controller::class;
        }

        return ViewController::class;
    }

    private static function labelFor(string $key): string
    {
        return Str::headline(str_replace('.', ' ', $key));
    }
}
