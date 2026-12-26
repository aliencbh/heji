<?php

namespace App\common\Providers;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Console\ClearCommand;
use Illuminate\Queue\Console\FlushFailedCommand;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

final class SiteQueueProtectionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $selected = $this->app->make(ConfigRepository::class)->get('heji.profile') !== null;

        // Also protect these commands when invoked without console events.
        ClearCommand::prohibit($selected);
        FlushFailedCommand::prohibit($selected);
    }

    public function boot(Dispatcher $events): void
    {
        if ($this->app->make(ConfigRepository::class)->get('heji.profile') === null) {
            return;
        }

        // Reject before command handlers run, including forced and scoped variants.
        // Keep failure records and batches until a retention policy is established.
        $events->listen(CommandStarting::class, function (CommandStarting $event): void {
            if (in_array($event->command, [
                'queue:clear',
                'queue:flush',
                'queue:forget',
                'queue:prune-failed',
                'queue:prune-batches',
            ], true)) {
                throw new RuntimeException('Selected site queue deletion command is prohibited.');
            }
        });
    }
}
