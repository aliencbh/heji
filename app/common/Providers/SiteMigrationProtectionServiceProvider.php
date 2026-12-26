<?php

namespace App\common\Providers;

use App\common\Foundation\SiteMigrationGuard;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class SiteMigrationProtectionServiceProvider extends ServiceProvider
{
    public function boot(Dispatcher $events): void
    {
        if ($this->app->make(ConfigRepository::class)->get('heji.profile') === null) {
            return;
        }

        // AppServiceProvider already sets the native production policy.
        // Extend it to selected development sites, without changing tests.
        DB::prohibitDestructiveCommands();

        $events->listen(CommandStarting::class, function (CommandStarting $event): void {
            SiteMigrationGuard::assertSafe(
                $event->command ?? '',
                $event->input->getOptions(),
                database_path(),
            );
        });
    }
}
