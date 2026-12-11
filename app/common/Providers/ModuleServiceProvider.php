<?php

namespace App\common\Providers;

use Illuminate\Support\ServiceProvider;

final class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (['common', 'shop', 'stock', 'recipe'] as $module) {
            $this->loadViewsFrom(resource_path("views/{$module}"), $module);
            $this->loadTranslationsFrom(base_path("lang/{$module}"), $module);
            $this->loadMigrationsFrom(database_path("{$module}/migrations"));
        }
    }
}
