<?php

namespace App\common\Providers;

use App\common\Foundation\SiteProfile;
use App\common\Services\DatabaseBackupDumper;
use App\common\Services\PgDumpDatabaseBackupDumper;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\ServiceProvider;

final class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DatabaseBackupDumper::class, PgDumpDatabaseBackupDumper::class);
    }

    public function boot(): void
    {
        $modules = ['common', 'shop', 'stock', 'recipe'];
        $profile = $this->app->make(ConfigRepository::class)->get('heji.profile');

        // SiteApplication validates the profile before providers are loaded.
        // Keep all modules available to the native, isolated test environment.
        $migrationModules = $profile === null ? $modules : ['common', match (SiteProfile::from($profile)) {
            SiteProfile::Shop, SiteProfile::ShopDev => 'shop',
            SiteProfile::Stock, SiteProfile::StockDev => 'stock',
            SiteProfile::Recipe, SiteProfile::RecipeDev => 'recipe',
        }];

        foreach ($modules as $module) {
            $this->loadViewsFrom(resource_path("views/{$module}"), $module);
            $this->loadTranslationsFrom(base_path("lang/{$module}"), $module);
        }

        // Laravel continues to load database/migrations through its native command.
        foreach ($migrationModules as $module) {
            $this->loadMigrationsFrom(database_path("{$module}/migrations"));
        }
    }
}
