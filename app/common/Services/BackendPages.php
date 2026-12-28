<?php

namespace App\common\Services;

use App\common\Http\Controllers\BackendCategoryController;
use Illuminate\Routing\ViewController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class BackendPages
{
    public const GROUPS = [
        ViewController::class => [
            'home' => '后台首页',
        ],
        BackendCategoryController::class => [
            'categories.index' => '分类管理',
            'categories.create' => '新增分类',
            'categories.edit' => '编辑分类',
            'categories.delete' => '删除分类',
            'categories.download' => '下载分类 CSV',
        ],
    ];

    /** @return array<class-string, array<string, string>> */
    public static function groups(): array
    {
        $groups = self::GROUPS;

        foreach (Route::getRoutes() as $route) {
            $page = self::pageFromMiddleware($route->gatherMiddleware());
            if ($page === null) {
                continue;
            }

            [, $key] = $page;
            $controller = self::controllerFor($route);
            $groups[$controller] ??= [];
            $groups[$controller][$key] ??= self::labelFor($key);
        }

        return $groups;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_merge(...array_values(self::groups()));
    }

    /** @param list<string> $middleware
     *  @return array{string, string}|null
     */
    private static function pageFromMiddleware(array $middleware): ?array
    {
        foreach ($middleware as $entry) {
            if (preg_match('/^can:(shop|stock|recipe)\.backend\.(.+)$/', $entry, $matches) !== 1) {
                continue;
            }

            return [$matches[1], $matches[2]];
        }

        return null;
    }

    private static function controllerFor(object $route): string
    {
        $controller = $route->getAction('controller');

        if (is_array($controller) && isset($controller[0]) && is_string($controller[0])) {
            return $controller[0];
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
