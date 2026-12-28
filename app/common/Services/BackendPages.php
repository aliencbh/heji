<?php

namespace App\common\Services;

use Closure;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Routing\ViewController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class BackendPages
{
    private const PAGE_LABELS = [
        'home' => '后台首页',
        'categories' => '分类管理',
        'roles' => '角色与页面权限',
        'database-audit' => '数据库日志',
        'error-logs' => '错误日志',
        'test-logs' => '测试日志',
        'database-backups' => '数据库备份',
        'server-status' => '服务器状态',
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
                    'label' => self::PAGE_LABELS[$page] ?? Str::headline(str_replace('-', ' ', $page)),
                    'controller' => $controller,
                    'actions' => [],
                ];
                $pages[$page]['actions'][$permission] ??= self::ACTION_LABELS[$action] ?? $label;
            }
        }

        return $pages;
    }

    private static function permissionFromRoute(RouteDefinition $route): ?string
    {
        foreach ($route->gatherMiddleware() as $entry) {
            if (! is_string($entry)) {
                continue;
            }

            if (preg_match('/^can:(shop|stock|recipe)\.backend\.(.+)$/', $entry, $matches) !== 1) {
                continue;
            }

            return $matches[2];
        }

        $name = $route->getName();
        if (! is_string($name)) {
            return null;
        }

        return preg_match('/^(shop|stock|recipe)\.backend\.(.+)$/', $name, $matches) === 1
            ? self::normalizeRoutePermission($matches[2])
            : null;
    }

    private static function normalizeRoutePermission(string $permission): string
    {
        if (! str_contains($permission, '.')) {
            return $permission;
        }

        $page = Str::before($permission, '.');
        $action = Str::after($permission, '.');
        $normalizedAction = match ($action) {
            'show' => 'index',
            'store' => 'create',
            'update', 'settings.update', 'membership' => 'edit',
            'confirm-deletion', 'destroy' => 'delete',
            default => $action,
        };

        return $page.'.'.$normalizedAction;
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
