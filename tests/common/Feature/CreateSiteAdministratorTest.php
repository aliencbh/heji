<?php

use App\common\Foundation\SiteProfile;
use App\common\Services\CreateSiteAdministrator;
use App\Models\User;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    $verifier = Mockery::mock(UncompromisedVerifier::class);
    $verifier->shouldReceive('verify')->andReturnTrue();
    $this->app->instance(UncompromisedVerifier::class, $verifier);
});

it('creates a new administrator with a hashed password but no verified email', function () {
    $password = 'Fixture-Strong-1234!';
    $user = app(CreateSiteAdministrator::class)->create('Admin_User', 'ADMIN@example.test', $password, $password)->refresh();

    expect($user->id)->toBe(User::DEVELOPER_ID)
        ->and($user->username)->toBe('admin_user')
        ->and($user->email)->toBe('admin@example.test')
        ->and($user->is_site_admin)->toBeTrue()
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->password)->not->toBe($password)
        ->and(Hash::check($password, $user->password))->toBeTrue();

    config(['heji.profile' => 'shop.dev']);
    expect(Gate::forUser($user)->allows('shop.admin'))->toBeFalse();
    $user->markEmailAsVerified();
    expect(Gate::forUser($user)->allows('shop.admin'))->toBeTrue();
});

it('keeps the reserved developer account when another administrator is created', function () {
    $developer = User::factory()->create(['id' => User::DEVELOPER_ID]);
    $password = 'Fixture-Strong-1234!';
    $administrator = app(CreateSiteAdministrator::class)->create('office_admin', 'office@example.test', $password, $password);

    expect($administrator->id)->toBeGreaterThan(User::DEVELOPER_ID)
        ->and($administrator->is_site_admin)->toBeTrue()
        ->and($developer->fresh()->email)->toBe($developer->email);
});

it('rejects invalid or weak administrator credentials without writing users', function (string $username, string $email, string $password, string $confirmation) {
    $before = User::count();
    expect(fn () => app(CreateSiteAdministrator::class)->create($username, $email, $password, $confirmation))
        ->toThrow(ValidationException::class);
    expect(User::count())->toBe($before);
})->with([
    'blank account' => ['', 'admin@example.test', 'Fixture-Strong-1234!', 'Fixture-Strong-1234!'],
    'invalid account' => ['invalid account', 'admin@example.test', 'Fixture-Strong-1234!', 'Fixture-Strong-1234!'],
    'invalid email' => ['admin', 'invalid', 'Fixture-Strong-1234!', 'Fixture-Strong-1234!'],
    'weak password' => ['admin', 'admin@example.test', 'weak', 'weak'],
    'confirmation' => ['admin', 'admin@example.test', 'Fixture-Strong-1234!', 'different'],
    'oversize bytes' => ['admin', 'admin@example.test', str_repeat('é', 37), str_repeat('é', 37)],
]);

it('rejects a compromised administrator password', function () {
    $verifier = Mockery::mock(UncompromisedVerifier::class);
    $verifier->shouldReceive('verify')->once()->andReturnFalse();
    $this->app->instance(UncompromisedVerifier::class, $verifier);
    $password = 'Fixture-Strong-1234!';
    expect(fn () => app(CreateSiteAdministrator::class)->create('admin', 'admin@example.test', $password, $password))
        ->toThrow(ValidationException::class);
    expect(User::where('email', 'admin@example.test')->exists())->toBeFalse();
});

it('rejects direct service creation when a site profile is forged without a selected application target', function () {
    config(['heji.profile' => 'shop.dev']);
    $before = User::count();
    $password = 'Fixture-Strong-1234!';

    expect(fn () => app(CreateSiteAdministrator::class)->create('admin', 'admin@example.test', $password, $password))
        ->toThrow(RuntimeException::class, 'An explicit site profile is required.');
    expect(User::count())->toBe($before);
});

it('never promotes an existing account even when email case differs', function () {
    $user = User::factory()->create(['email' => 'Existing@example.test'])->refresh();
    $password = 'Fixture-Strong-1234!';
    expect(fn () => app(CreateSiteAdministrator::class)->create('admin', 'existing@example.test', $password, $password))
        ->toThrow(ValidationException::class);
    expect($user->fresh()->is_site_admin)->toBeFalse();
});

it('refuses the native environment even if a config profile is forged', function () {
    config(['heji.profile' => 'shop.dev']);
    expect(fn () => app(CreateSiteAdministrator::class)->assertTarget())->toThrow(RuntimeException::class);
});

it('registers the command and rejects noninteractive execution', function () {
    $this->artisan('heji:admin:create', ['--no-interaction' => true])
        ->expectsOutput('Interactive input is required.')
        ->assertFailed();
});

it('refuses an interactive command without a real selected profile', function () {
    $this->artisan('heji:admin:create')
        ->expectsOutput('Administrator creation failed. Check the selected site, account, email and password requirements.')
        ->assertFailed();
});

it('does not create an administrator when the operator cancels', function () {
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $creator->shouldNotReceive('create');
    $this->app->instance(CreateSiteAdministrator::class, $creator);
    $this->artisan('heji:admin:create')
        ->expectsConfirmation('Create an administrator for shop.dev?', 'no')
        ->expectsOutput('Cancelled.')
        ->assertFailed();
});

it('passes the confirmed interactive credentials to the creator without printing them', function () {
    $creator = Mockery::mock(CreateSiteAdministrator::class);
    $creator->shouldReceive('assertTarget')->once()->andReturn(SiteProfile::ShopDev);
    $creator->shouldReceive('create')->once()->with('admin', 'admin@example.test', 'Fixture-Strong-1234!', 'Fixture-Strong-1234!')->andReturn(new User);
    $this->app->instance(CreateSiteAdministrator::class, $creator);
    $this->artisan('heji:admin:create')
        ->expectsConfirmation('Create an administrator for shop.dev?', 'yes')
        ->expectsQuestion('Account', 'admin')
        ->expectsQuestion('Email', 'admin@example.test')
        ->expectsQuestion('Password (at least 16 characters)', 'Fixture-Strong-1234!')
        ->expectsQuestion('Confirm password', 'Fixture-Strong-1234!')
        ->doesntExpectOutputToContain('Fixture-Strong-1234!')
        ->expectsOutput('Administrator created. Verify the email through the normal login flow before accessing the backend.')
        ->assertSuccessful();
});
