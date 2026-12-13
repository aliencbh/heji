<?php

use App\common\Foundation\SiteWorkerGuard;
use App\common\Providers\SiteWorkerProtectionServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArrayInput;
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
        $app->instance('config', new Repository(['heji' => ['profile' => $profile]]));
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

        $daemon = new CommandStarting('queue:work', $input, $output);
        if ($profile !== null && ! SiteWorkerGuard::supportsNativeTimeout()) {
            expect(fn () => $events->dispatch($daemon))
                ->toThrow(RuntimeException::class, 'requires PHP PCNTL timeout support');
        } else {
            expect(fn () => $events->dispatch($daemon))->not->toThrow(RuntimeException::class);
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
