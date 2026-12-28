<?php

use App\common\Http\Controllers\DatabaseBackupController;
use App\common\Services\BackendPages;
use App\common\Services\ServerStatusService;
use App\Models\User;
use App\Rules\BcryptPasswordLength;
use Carbon\CarbonImmutable;
use Illuminate\Routing\ViewController;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

pest()->extend(TestCase::class);

it('enforces the bcrypt byte limit using the Laravel validation callback', function (string $password, bool $valid) {
    $validator = Validator::make(
        ['password' => $password],
        ['password' => ['required', 'string', new BcryptPasswordLength]],
    );

    expect($validator->passes())->toBe($valid);

    if (! $valid) {
        expect($validator->errors()->first('password'))->toBe('The password may not exceed 72 bytes.');
    }
})->with([
    'ascii below limit' => [str_repeat('a', 71), true],
    'ascii at limit' => [str_repeat('a', 72), true],
    'ascii above limit' => [str_repeat('a', 73), false],
    'multibyte at limit' => [str_repeat('界', 24), true],
    'multibyte above limit' => [str_repeat('界', 24).'a', false],
    'four-byte characters at limit' => [str_repeat('😀', 18), true],
    'four-byte characters above limit' => [str_repeat('😀', 18).'a', false],
]);

it('leaves non-string password rejection to the string validation rule', function () {
    $validator = Validator::make(
        ['password' => ['invalid']],
        ['password' => ['required', 'string', new BcryptPasswordLength]],
    );

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('password'))->toBeTrue();
});

it('uses immutable user timestamps without exposing or mass assigning the manager confirmation', function () {
    $user = new User;
    $user->setDateFormat('Y-m-d H:i:s');

    $fields = ['email_verified_at', 'two_factor_confirmed_at', 'manager_confirmed_at', 'created_at', 'updated_at'];
    $user->forceFill(array_fill_keys($fields, '2026-12-28 12:00:00'));

    expect(Date::now())->toBeInstanceOf(CarbonImmutable::class);
    foreach ($fields as $field) {
        $date = $user->getAttribute($field);
        expect($date)->toBeInstanceOf(CarbonImmutable::class)
            ->and($date->format('Y-m-d H:i:s'))->toBe('2026-12-28 12:00:00')
            ->and($date->addDay()->toDateString())->toBe('2026-12-29')
            ->and($user->getAttribute($field)->toDateString())->toBe('2026-12-28');
    }

    expect($user->isFillable('manager_confirmed_at'))->toBeFalse()
        ->and($user->toArray())->not->toHaveKey('manager_confirmed_at');

    $user->forceFill(array_fill_keys($fields, null));
    foreach ($fields as $field) {
        expect($user->getAttribute($field))->toBeNull();
    }
});

it('parses inclusive backup date boundaries and accepts an omitted filter', function () {
    $controller = new DatabaseBackupController;
    $parse = new ReflectionMethod($controller, 'parseDate');
    $range = new ReflectionMethod($controller, 'dateRange');

    expect($parse->invoke($controller, null, true))->toBeNull()
        ->and($parse->invoke($controller, null, false))->toBeNull()
        ->and($range->invoke($controller, []))->toBe([null, null]);

    [$from, $to] = $range->invoke($controller, ['from' => '2028-02-29', 'to' => '2028-02-29']);
    expect($from)->toBeInstanceOf(CarbonImmutable::class)
        ->and($to)->toBeInstanceOf(CarbonImmutable::class)
        ->and($from->format('Y-m-d H:i:s.u'))->toBe('2028-02-29 00:00:00.000000')
        ->and($to->format('Y-m-d H:i:s.u'))->toBe('2028-02-29 23:59:59.999999');

    expect(fn () => $range->invoke($controller, ['from' => '2028-03-01', 'to' => '2028-02-29']))
        ->toThrow(ValidationException::class);
});

it('rejects malformed or normalized backup dates as validation errors', function (string $date) {
    $controller = new DatabaseBackupController;
    $parse = new ReflectionMethod($controller, 'parseDate');

    expect(fn () => $parse->invoke($controller, $date, true))->toThrow(ValidationException::class);
})->with([
    'invalid text' => ['not-a-date'],
    'invalid leap day' => ['2027-02-29'],
    'invalid month' => ['2028-13-01'],
    'invalid day' => ['2028-02-30'],
    'noncanonical format' => ['2028-2-9'],
    'empty string' => [''],
    'embedded null' => ["2028-02-29\0"],
]);

it('discovers permissions through the route collection interface without exposing privileged routes', function () {
    Route::get('/phpstan-regression-report', fn (): string => 'ok')
        ->middleware('can:shop.backend.phpstan-report.index')
        ->name('shop.backend.phpstan-report.index');

    Route::get('/phpstan-regression-private', fn (): string => 'ok')
        ->middleware(['can:shop.backend.phpstan-private.index', 'can:shop.roles.permissions,role'])
        ->name('shop.backend.phpstan-private.index');

    expect(BackendPages::groups()[ViewController::class])->toHaveKey('phpstan-report.index')
        ->and(BackendPages::labels())->toHaveKey('phpstan-report.index')
        ->not->toHaveKey('phpstan-private.index')
        ->and(BackendPages::pages()['phpstan-report']['controller'])->toBe(ViewController::class)
        ->and(BackendPages::pages()['phpstan-report']['actions'])->toBe(['phpstan-report.index' => '查看']);
});

it('preserves CPU load values and represents an unsupported probe as null', function () {
    $service = new ServerStatusService;
    $loads = new ReflectionMethod($service, 'cpuLoads');

    expect($loads->invoke($service, [0.25, 1.5, 2.75]))->toBe([
        'load_1m' => 0.25, 'load_5m' => 1.5, 'load_15m' => 2.75,
    ])->and($loads->invoke($service, [0.0, 0.0, 0.0]))->toBe([
        'load_1m' => 0.0, 'load_5m' => 0.0, 'load_15m' => 0.0,
    ])->and($loads->invoke($service, false))->toBe([
        'load_1m' => null, 'load_5m' => null, 'load_15m' => null,
    ]);

    $cpu = (new ReflectionMethod($service, 'cpu'))->invoke($service);
    expect($cpu['cores'])->toBeInt()->toBeGreaterThanOrEqual(1);
    foreach (['load_1m', 'load_5m', 'load_15m'] as $key) {
        expect($cpu[$key] === null || is_float($cpu[$key]))->toBeTrue();
    }
});

it('normalizes disk capacity and safely handles failed probes or zero capacity', function () {
    $service = new ServerStatusService;
    $disk = new ReflectionMethod($service, 'diskMetrics');

    expect($disk->invoke($service, 1000.0, 250.0))->toBe([
        'total_bytes' => 1000, 'free_bytes' => 250, 'used_percent' => 75.0,
    ])->and($disk->invoke($service, 1000.0, 0.0))->toBe([
        'total_bytes' => 1000, 'free_bytes' => 0, 'used_percent' => 100.0,
    ])->and($disk->invoke($service, 1000.0, 1000.0))->toBe([
        'total_bytes' => 1000, 'free_bytes' => 1000, 'used_percent' => 0.0,
    ]);

    foreach ([[false, 250.0], [1000.0, false], [0.0, 0.0], [0.5, 0.0]] as [$total, $free]) {
        expect($disk->invoke($service, $total, $free))->toBe([
            'total_bytes' => null, 'free_bytes' => null, 'used_percent' => null,
        ]);
    }

    $actual = (new ReflectionMethod($service, 'disk'))->invoke($service);
    expect($actual)->toHaveKeys(['total_bytes', 'free_bytes', 'used_percent']);
    if ($actual['total_bytes'] !== null) {
        expect($actual['total_bytes'])->toBeInt()->toBeGreaterThan(0)
            ->and($actual['free_bytes'])->toBeInt()->toBeGreaterThanOrEqual(0)
            ->and($actual['used_percent'])->toBeFloat();
    }
});
