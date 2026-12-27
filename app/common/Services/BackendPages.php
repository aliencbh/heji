<?php

namespace App\common\Services;

use App\common\Http\Controllers\BackendCategoryController;
use Illuminate\Routing\ViewController;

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

    /** @return array<string, string> */
    public static function labels(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }
}
