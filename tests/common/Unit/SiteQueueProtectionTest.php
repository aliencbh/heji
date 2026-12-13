<?php

use App\common\Providers\SiteQueueProtectionServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Queue\Console\ClearCommand;
use Illuminate\Queue\Console\FlushFailedCommand;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

it('registers queue deletion protection in the common providers', function () {
    expect(require dirname(__DIR__, 3).'/bootstrap/common/providers.php')
        ->toContain(SiteQueueProtectionServiceProvider::class);
});

it('protects queue deletion commands only for selected sites', function (?string $profile) {
    $previous = Application::getInstance();
    $clearFlag = new ReflectionProperty(ClearCommand::class, 'prohibitedFromRunning');
    $flushFlag = new ReflectionProperty(FlushFailedCommand::class, 'prohibitedFromRunning');
    $wasClear = $clearFlag->getValue();
    $wasFlush = $flushFlag->getValue();

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('config', new Repository(['heji' => ['profile' => $profile]]));
        $events = new Dispatcher($app);
        $provider = new SiteQueueProtectionServiceProvider($app);
        $provider->register();
        $provider->boot($events);

        expect($clearFlag->getValue())->toBe($profile !== null)
            ->and($flushFlag->getValue())->toBe($profile !== null)
            ->and($events->hasListeners(CommandStarting::class))->toBe($profile !== null);

        foreach ([
            ['queue:clear', []],
            ['queue:clear', ['connection' => 'redis', '--queue' => 'fixture', '--force' => true]],
            ['queue:flush', []],
            ['queue:flush', ['--hours' => '24', '--queue' => 'fixture']],
            ['queue:forget', ['id' => ['fixture']]],
            ['queue:prune-failed', ['--hours' => '0']],
            ['queue:prune-batches', ['--hours' => '0', '--unfinished' => '0', '--cancelled' => '0']],
        ] as [$name, $arguments]) {
            $event = new CommandStarting($name, new ArrayInput($arguments), new BufferedOutput);
            if ($profile === null) {
                expect(fn () => $events->dispatch($event))->not->toThrow(RuntimeException::class);
            } else {
                expect(fn () => $events->dispatch($event))
                    ->toThrow(RuntimeException::class, 'Selected site queue deletion command is prohibited.');
            }
        }

        foreach (['queue:failed', 'queue:restart', 'queue:retry', 'queue:monitor', 'list'] as $name) {
            $event = new CommandStarting($name, new ArrayInput([]), new BufferedOutput);
            expect(fn () => $events->dispatch($event))->not->toThrow(RuntimeException::class);
        }
    } finally {
        ClearCommand::prohibit($wasClear);
        FlushFailedCommand::prohibit($wasFlush);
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

it('blocks native clear and flush handlers even without command events', function (string $class, array $input, int $exitCode) {
    $previous = Application::getInstance();
    $clearFlag = new ReflectionProperty(ClearCommand::class, 'prohibitedFromRunning');
    $flushFlag = new ReflectionProperty(FlushFailedCommand::class, 'prohibitedFromRunning');
    $wasClear = $clearFlag->getValue();
    $wasFlush = $flushFlag->getValue();

    try {
        $app = new Application(dirname(__DIR__, 3));
        $app->instance('env', 'testing');
        $app->instance('config', new Repository(['heji' => ['profile' => 'shop']]));
        $app->bind('queue', fn () => throw new LogicException('Queue must not be resolved.'));
        $app->bind('queue.failer', fn () => throw new LogicException('Failed job provider must not be resolved.'));
        (new SiteQueueProtectionServiceProvider($app))->register();

        $command = new $class;
        $command->setLaravel($app);
        $tester = new CommandTester($command);

        // Laravel's native flush handler returns void when prohibited (exit 0).
        // The CommandStarting guard supplies a failure for the normal CLI path.
        expect($tester->execute($input, ['interactive' => false]))->toBe($exitCode)
            ->and($tester->getDisplay())->toContain('This command is prohibited');
        expect($app->resolved('queue'))->toBeFalse()
            ->and($app->resolved('queue.failer'))->toBeFalse();
    } finally {
        ClearCommand::prohibit($wasClear);
        FlushFailedCommand::prohibit($wasFlush);
        Application::setInstance($previous);
    }
})->with([
    'clear default' => [ClearCommand::class, [], 1],
    'clear forced' => [ClearCommand::class, ['connection' => 'redis', '--queue' => 'fixture', '--force' => true], 1],
    'flush default' => [FlushFailedCommand::class, [], 0],
    'flush scoped' => [FlushFailedCommand::class, ['--hours' => '24', '--queue' => 'fixture'], 0],
]);
