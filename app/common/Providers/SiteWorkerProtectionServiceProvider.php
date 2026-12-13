<?php

namespace App\common\Providers;

use App\common\Foundation\SiteWorkerGuard;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

final class SiteWorkerProtectionServiceProvider extends ServiceProvider
{
    public function boot(Dispatcher $events): void
    {
        if ($this->app['config']->get('heji.profile') === null) {
            return;
        }

        $events->listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! in_array($event->command, ['queue:work', 'queue:listen'], true)) {
                return;
            }

            SiteWorkerGuard::assertSafe(
                $event->command,
                $event->input->hasOption('once') && (bool) $event->input->getOption('once'),
                SiteWorkerGuard::supportsNativeTimeout(),
            );
        });
    }
}
