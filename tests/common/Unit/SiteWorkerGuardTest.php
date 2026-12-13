<?php

use App\common\Foundation\SiteProfile;
use App\common\Foundation\SiteWorkerGuard;
use App\common\Providers\SiteWorkerProtectionServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\BufferedOutput;

it('registers the worker protection provider in the common providers', function () {
    expect(require dirname(__DIR__, 3).'/bootstrap/common/providers.php')
        ->toContain(SiteWorkerProtectionServiceProvider::class);
});

it('checks the current PHP native timeout capabilities', function () {
    $expected = extension_loaded('pcntl');
    foreach (['pcntl_async_signals', 'pcntl_signal', 'pcntl_alarm'] as $function) {
        $expected = $expected && function_exists($function);
    }

    expect(SiteWorkerGuard::supportsNativeTimeout())->toBe($expected);
});

it('rejects unsupported worker execution modes', function (string $command, bool $once, bool $supported, string $message) {
    expect(fn () => SiteWorkerGuard::assertSafe($command, $once, $supported))
        ->toThrow(RuntimeException::class, $message);
})->with([
    'no pcntl' => ['queue:work', false, false, 'requires PHP PCNTL timeout support'],
    'one shot with pcntl' => ['queue:work', true, true, 'validated queue worker execution mode'],
    'one shot without pcntl' => ['queue:work', true, false, 'validated queue worker execution mode'],
    'listener with pcntl' => ['queue:listen', false, true, 'validated queue worker execution mode'],
    'listener without pcntl' => ['queue:listen', false, false, 'validated queue worker execution mode'],
]);

it('allows supported daemon mode and unrelated commands', function (string $command, bool $once, bool $supported) {
    expect(fn () => SiteWorkerGuard::assertSafe($command, $once, $supported))
        ->not->toThrow(RuntimeException::class);
})->with([
    ['queue:work', false, true],
    ['queue:failed', false, false],
    ['list', false, false],
]);

it('applies the worker policy to command starting events only for selected sites', function (?string $profile) {
    $previous = Application::getInstance();

    try {
        $app = new Application(dirname(__DIR__, 3));
        $identity = $profile === null ? 'heji_shop' : 'heji_'.str_replace('.', '_', $profile);
        $app->instance('config', new Repository([
            'heji' => ['profile' => $profile],
            'queue' => [
                'default' => 'redis',
                'connections' => ['redis' => [
                    'driver' => 'redis', 'connection' => 'default', 'queue' => $identity,
                    'retry_after' => 90, 'block_for' => null, 'after_commit' => true,
                ]],
                'failed' => ['driver' => 'database-uuids', 'database' => 'pgsql', 'table' => 'failed_jobs'],
                'batching' => ['database' => 'pgsql', 'table' => 'job_batches'],
            ],
        ]));
        $events = new Dispatcher($app);
        (new SiteWorkerProtectionServiceProvider($app))->boot($events);

        expect($events->hasListeners(CommandStarting::class))->toBe($profile !== null);
        $output = new BufferedOutput;
        $input = new ArrayInput([]);
        $oneShot = new ArrayInput(['--once' => true], new InputDefinition([
            new InputOption('once', null, InputOption::VALUE_NONE),
        ]));

        expect(fn () => $events->dispatch(new CommandStarting('list', $input, $output)))
            ->not->toThrow(RuntimeException::class);

        foreach ([new CommandStarting('queue:listen', $input, $output), new CommandStarting('queue:work', $oneShot, $output)] as $event) {
            if ($profile === null) {
                expect(fn () => $events->dispatch($event))->not->toThrow(RuntimeException::class);
            } else {
                expect(fn () => $events->dispatch($event))
                    ->toThrow(RuntimeException::class, 'validated queue worker execution mode');
            }
        }

        $definition = new InputDefinition([new InputArgument('connection', InputArgument::OPTIONAL)]);
        foreach (hejiWorkerOptionsFixture() as $key => $value) {
            $definition->addOption(is_bool($value)
                ? new InputOption($key, null, InputOption::VALUE_NONE)
                : new InputOption($key, null, InputOption::VALUE_OPTIONAL, '', $value));
        }
        $daemonInput = new ArrayInput([], $definition);
        $daemon = new CommandStarting('queue:work', $daemonInput, $output);
        if ($profile !== null && ! SiteWorkerGuard::supportsNativeTimeout()) {
            expect(fn () => $events->dispatch($daemon))
                ->toThrow(RuntimeException::class, 'requires PHP PCNTL timeout support');
        } else {
            expect(fn () => $events->dispatch($daemon))->not->toThrow(RuntimeException::class);
            if ($profile !== null) {
                $daemonInput->setOption('timeout', '90');
                expect(fn () => $events->dispatch($daemon))
                    ->toThrow(RuntimeException::class, 'worker options mismatch');
                $daemonInput->setOption('timeout', '60');
                $app['config']->set('queue.connections.redis.after_commit', false);
                expect(fn () => $events->dispatch($daemon))
                    ->toThrow(RuntimeException::class, 'Site queue configuration mismatch');
            }
        }
    } finally {
        Application::setInstance($previous);
    }
})->with([
    'shop' => ['shop'],
    'shop.dev' => ['shop.dev'],
    'stock' => ['stock'],
    'stock.dev' => ['stock.dev'],
    'recipe' => ['recipe'],
    'recipe.dev' => ['recipe.dev'],
    'native environment' => [null],
]);

function hejiWorkerOptionsFixture(): array
{
    return [
        'queue' => null, 'force' => false, 'once' => false, 'daemon' => false,
        'timeout' => 60, 'tries' => 3, 'backoff' => 10, 'delay' => 0,
        'sleep' => 3, 'memory' => 128, 'max-jobs' => 1000, 'max-time' => 3600, 'rest' => 0,
    ];
}

it('accepts the approved worker options for every site', function (SiteProfile $profile) {
    $identity = 'heji_'.str_replace('.', '_', $profile->value);
    $options = hejiWorkerOptionsFixture();

    expect(fn () => SiteWorkerGuard::assertOptions($profile, null, $options))
        ->not->toThrow(RuntimeException::class);

    foreach ($options as $key => $value) {
        if (is_int($value)) {
            $options[$key] = (string) $value;
        }
    }
    $options['queue'] = $identity;

    expect(fn () => SiteWorkerGuard::assertOptions($profile, 'redis', $options))
        ->not->toThrow(RuntimeException::class);
})->with(array_map(fn (SiteProfile $profile) => [$profile], SiteProfile::cases()));

it('rejects an alternate worker connection', function (mixed $connection) {
    expect(fn () => SiteWorkerGuard::assertOptions(SiteProfile::Shop, $connection, hejiWorkerOptionsFixture()))
        ->toThrow(RuntimeException::class, 'worker options mismatch');
})->with(['database' => ['database'], 'sync' => ['sync'], 'empty' => [''], 'boolean' => [false]]);

it('rejects unsafe worker option values', function (string $key, mixed $value) {
    $options = hejiWorkerOptionsFixture();
    $options[$key] = $value;

    expect(fn () => SiteWorkerGuard::assertOptions(SiteProfile::Shop, 'redis', $options))
        ->toThrow(RuntimeException::class, 'worker options mismatch');
})->with([
    'foreign queue' => ['queue', 'heji_stock'],
    'development queue' => ['queue', 'heji_shop_dev'],
    'multiple queues' => ['queue', 'heji_shop,heji_stock'],
    'empty queue' => ['queue', ''],
    'force' => ['force', true],
    'string force' => ['force', 'false'],
    'one shot' => ['once', true],
    'deprecated daemon' => ['daemon', true],
    'disabled timeout' => ['timeout', 0],
    'retry boundary' => ['timeout', 90],
    'short timeout' => ['timeout', 30],
    'malformed timeout' => ['timeout', '60s'],
    'noncanonical timeout' => ['timeout', '060'],
    'float timeout' => ['timeout', 60.0],
    'unlimited attempts' => ['tries', 0],
    'default attempts' => ['tries', 1],
    'too many attempts' => ['tries', 4],
    'zero backoff' => ['backoff', 0],
    'deprecated delay override' => ['delay', 20],
    'zero sleep' => ['sleep', 0],
    'unlimited memory' => ['memory', 0],
    'percentage memory' => ['memory', '100%'],
    'unlimited jobs' => ['max-jobs', 0],
    'unlimited time' => ['max-time', 0],
    'rest override' => ['rest', 1],
]);

it('rejects a missing required worker option including explicit null queue', function (string $key) {
    $options = hejiWorkerOptionsFixture();
    unset($options[$key]);

    expect(fn () => SiteWorkerGuard::assertOptions(SiteProfile::Shop, 'redis', $options))
        ->toThrow(RuntimeException::class, 'worker options mismatch');
})->with(array_keys(hejiWorkerOptionsFixture()));
