<?php

use App\Providers\AppServiceProvider;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('registers the application provider and enables its defaults during normal bootstrap', function () {
    expect(app()->getProvider(AppServiceProvider::class))->toBeInstanceOf(AppServiceProvider::class);
    expect(Date::now())->toBeInstanceOf(CarbonImmutable::class);
    expect(app()->environment())->toBe('testing');
    expect(Vite::getFacadeRoot()->hotFile())->toBe(storage_path('framework/vite.hot.disabled'));
    expect(Password::default()->appliedRules())->toMatchArray([
        'min' => 8,
        'mixedCase' => false,
        'letters' => false,
        'numbers' => false,
        'symbols' => false,
        'uncompromised' => false,
    ]);
});

it('uses the Vite hot file only when the development server is explicitly enabled', function () {
    $provider = app()->getProvider(AppServiceProvider::class);
    $original = config('heji.vite_dev_server');

    try {
        config(['heji.vite_dev_server' => false]);
        $provider->boot();
        expect(Vite::getFacadeRoot()->hotFile())->toBe(storage_path('framework/vite.hot.disabled'));

        config(['heji.vite_dev_server' => true]);
        $provider->boot();
        expect(Vite::getFacadeRoot()->hotFile())->toBe(storage_path('framework/vite.hot'));
    } finally {
        config(['heji.vite_dev_server' => $original]);
        $provider->boot();
    }
});

it('sets environment-specific security defaults without running database commands', function (string $environment, string $url, bool $https) {
    $application = app();
    $provider = $application->getProvider(AppServiceProvider::class);
    $originalEnvironment = $application->environment();
    $originalConfigEnvironment = config('app.env');
    $originalUrl = config('app.url');
    $scheme = new ReflectionProperty(URL::getFacadeRoot(), 'forceScheme');
    $originalScheme = $scheme->getValue(URL::getFacadeRoot());
    $production = $environment === 'production';

    try {
        $application->instance('env', $environment);
        config(['app.env' => $environment, 'app.url' => $url]);
        URL::forceScheme(null);
        $provider->boot();

        expect(Date::now())->toBeInstanceOf(CarbonImmutable::class);
        expect($scheme->getValue(URL::getFacadeRoot()))->toBe($https ? 'https://' : null);
        expect(Password::default()->appliedRules())->toMatchArray([
            'min' => $production ? 12 : 8,
            'mixedCase' => $production,
            'letters' => $production,
            'numbers' => $production,
            'symbols' => $production,
            'uncompromised' => $production,
            'compromisedThreshold' => 0,
        ]);

        foreach ([FreshCommand::class, RefreshCommand::class, ResetCommand::class, RollbackCommand::class, WipeCommand::class] as $command) {
            // Inspect Laravel's command guard only; never execute these commands.
            expect((new ReflectionProperty($command, 'prohibitedFromRunning'))->getValue())->toBe($production);
        }
    } finally {
        $application->instance('env', $originalEnvironment);
        config(['app.env' => $originalConfigEnvironment, 'app.url' => $originalUrl]);
        $provider->boot();
        URL::forceScheme($originalScheme === null ? null : rtrim($originalScheme, ':/'));
    }
})->with([
    'production' => ['production', 'http://example.test', true],
    'local HTTP' => ['local', 'http://localhost', false],
    'local HTTPS' => ['local', 'https://localhost', true],
    'testing' => ['testing', 'http://localhost', false],
]);

it('enforces production password strength and rejects a compromised password without network access', function () {
    $application = app();
    $originalEnvironment = $application->environment();
    $originalConfigEnvironment = config('app.env');
    $provider = $application->getProvider(AppServiceProvider::class);
    $scheme = new ReflectionProperty(URL::getFacadeRoot(), 'forceScheme');
    $originalScheme = $scheme->getValue(URL::getFacadeRoot());
    $originalVerifier = $application->make(UncompromisedVerifier::class);
    $safe = 'Fixture-Safe-42!';
    $compromised = 'Fixture-Leaked-42!';

    try {
        $application->instance('env', 'production');
        config(['app.env' => 'production']);
        $provider->boot();

        $verifier = Mockery::mock(UncompromisedVerifier::class);
        $verifier->shouldReceive('verify')->once()->with(['value' => $safe, 'threshold' => 0])->andReturnTrue();
        $verifier->shouldReceive('verify')->once()->with(['value' => $compromised, 'threshold' => 0])->andReturnFalse();
        $application->instance(UncompromisedVerifier::class, $verifier);

        foreach (['Aa1!', 'lowercase-only-123!', 'UPPERCASE-ONLY-123!', 'NoNumberHere!', 'NoSymbolsHere123', '123456789012!'] as $weak) {
            expect(Validator::make(['password' => $weak], ['password' => [Password::required()]])->fails())->toBeTrue();
        }

        expect(Validator::make(['password' => $safe], ['password' => [Password::required()]])->passes())->toBeTrue();
        expect(Validator::make(['password' => $compromised], ['password' => [Password::required()]])->fails())->toBeTrue();
    } finally {
        $application->instance(UncompromisedVerifier::class, $originalVerifier);
        $application->instance('env', $originalEnvironment);
        config(['app.env' => $originalConfigEnvironment]);
        $provider->boot();
        URL::forceScheme($originalScheme === null ? null : rtrim($originalScheme, ':/'));
    }
});
