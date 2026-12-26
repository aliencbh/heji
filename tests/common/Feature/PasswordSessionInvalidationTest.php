<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

/** @return array<string, string> */
function passwordSessionBrowserCookies(?Cookie $cookie = null): array
{
    // Each simulated browser starts with a fresh guard and loads its own session from the store.
    Auth::forgetGuards();
    session()->flush();

    return $cookie === null ? [] : [$cookie->getName() => $cookie->getValue()];
}

function passwordSessionLogin(TestCase $test, User $user): Cookie
{
    $response = $test->call('POST', route('login.store'), [
        'username' => $user->username,
        'password' => 'password',
    ], passwordSessionBrowserCookies())->assertRedirect()->assertSessionHasNoErrors();

    $test->assertAuthenticatedAs($user);
    $response->assertCookie(config('session.cookie'));

    return $response->getCookie(config('session.cookie'), decrypt: false);
}

beforeEach(function () {
    $this->withoutVite();
});

it('keeps the current browser signed in and invalidates other sessions after a password change', function () {
    $user = User::factory()->create();
    $currentBrowser = passwordSessionLogin($this, $user);
    $otherBrowser = passwordSessionLogin($this, $user);

    $this->call('GET', route('profile.edit'), [], passwordSessionBrowserCookies($otherBrowser))
        ->assertOk();

    $this->call('PUT', route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-settings-password',
        'password_confirmation' => 'new-settings-password',
    ], passwordSessionBrowserCookies($currentBrowser))->assertRedirect()->assertSessionHasNoErrors();

    expect(Hash::check('new-settings-password', $user->refresh()->password))->toBeTrue();

    $this->call('GET', route('profile.edit'), [], passwordSessionBrowserCookies($currentBrowser))
        ->assertOk();
    $this->assertAuthenticatedAs($user);

    $this->call('GET', route('profile.edit'), [], passwordSessionBrowserCookies($otherBrowser))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});

it('invalidates existing browser sessions after a password reset', function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    $user = User::factory()->create();
    $browsers = [passwordSessionLogin($this, $user), passwordSessionLogin($this, $user)];

    foreach ($browsers as $browser) {
        $this->call('GET', route('profile.edit'), [], passwordSessionBrowserCookies($browser))
            ->assertOk();
    }

    $token = Password::broker(config('fortify.passwords'))->createToken($user);

    $this->call('POST', route('password.update'), [
        'email' => $user->email,
        'token' => $token,
        'password' => 'new-reset-password',
        'password_confirmation' => 'new-reset-password',
    ], passwordSessionBrowserCookies())->assertRedirect(route('login'))->assertSessionHasNoErrors();

    expect(Hash::check('new-reset-password', $user->refresh()->password))->toBeTrue();

    foreach ($browsers as $browser) {
        $this->call('GET', route('profile.edit'), [], passwordSessionBrowserCookies($browser))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
});
