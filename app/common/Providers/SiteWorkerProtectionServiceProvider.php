<?php

namespace App\common\Providers;

use App\common\Foundation\SiteProfile;
use App\common\Foundation\SiteQueueGuard;
use App\common\Foundation\SiteWorkerGuard;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

final class SiteWorkerProtectionServiceProvider extends ServiceProvider
{
    public function boot(Dispatcher $events): void
    {
        $profile = $this->app->make(ConfigRepository::class)->get('heji.profile');

        if ($profile === null) {
            return;
        }

        $site = SiteProfile::from($profile);

        $events->listen(CommandStarting::class, function (CommandStarting $event) use ($site): void {
            if (! in_array($event->command, ['queue:work', 'queue:listen'], true)) {
                return;
            }

            SiteWorkerGuard::assertSafe(
                $event->command,
                $event->input->hasOption('once') && (bool) $event->input->getOption('once'),
                SiteWorkerGuard::supportsNativeTimeout(),
            );

            // Recheck the resolved queue configuration before trusting defaults.
            SiteQueueGuard::assertSafe($site, $this->app->make(ConfigRepository::class)->get('queue'));
            SiteWorkerGuard::assertOptions(
                $site,
                $event->input->getArguments()['connection'] ?? null,
                $event->input->getOptions(),
            );
        });
    }
}
