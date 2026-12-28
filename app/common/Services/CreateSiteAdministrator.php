<?php

namespace App\common\Services;

use App\common\Foundation\SiteApplication;
use App\common\Foundation\SiteProfile;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Historical service name retained for callers that validate a site target.
 * Account creation no longer grants the retired administrator privilege.
 */
class CreateSiteAdministrator
{
    use ProfileValidationRules;

    public function assertTarget(): SiteProfile
    {
        $app = app();
        $profile = $app instanceof SiteApplication ? $app->siteProfile() : null;

        if ($profile === null || config('heji.profile') !== $profile->value
            || ! $app->environment($profile->expectedEnvironment())
            || config('database.default') !== 'pgsql') {
            throw new RuntimeException('An explicit site profile is required.');
        }

        $expected = 'heji_'.str_replace('.', '_', $profile->value);
        $identity = DB::connection('pgsql')->selectOne('select current_database() as database_name, current_user as user_name');

        if ($identity === null || $identity->database_name !== $expected || $identity->user_name !== $expected) {
            throw new RuntimeException('Site database identity mismatch.');
        }

        return $profile;
    }

    /** Create a new account only; never promote or overwrite an existing account. */
    public function create(string $username, string $email, string $password, string $confirmation): User
    {
        return $this->createAccount($username, $email, $password, $confirmation, false);
    }

    /** Explicitly provision the reserved manager account, never a replacement. */
    public function createManager(string $username, string $email, string $password, string $confirmation): User
    {
        return $this->createAccount($username, $email, $password, $confirmation, true);
    }

    /** Activate an existing verified ID 2 only after its owner is confirmed. */
    public function confirmManager(string $username, string $email): User
    {
        $this->assertManagerTarget();

        $username = Str::lower(trim($username));
        $email = Str::lower(trim($email));

        Validator::make(['username' => $username, 'email' => $email], [
            'username' => $this->usernameFormatRules(),
            'email' => ['required', 'string', 'email', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($username, $email): User {
            DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');
            $this->requireVerifiedDeveloper();

            $account = User::query()->lockForUpdate()->find(User::MANAGER_ID);

            if ($account === null || $account->username !== $username
                || $account->email !== $email || $account->email_verified_at === null) {
                throw ValidationException::withMessages(['username' => 'The verified reserved manager account does not match.']);
            }

            if ($account->manager_confirmed_at === null) {
                $account->forceFill(['manager_confirmed_at' => now()])->save();
            }

            return $account;
        }, attempts: 3);
    }

    private function requireVerifiedDeveloper(): void
    {
        if (! User::query()->whereKey(User::DEVELOPER_ID)->whereNotNull('email_verified_at')->exists()) {
            throw new RuntimeException('A verified reserved developer account is required first.');
        }
    }

    private function assertManagerTarget(): void
    {
        if (config('heji.profile') !== null || ! app()->environment('testing')) {
            $this->assertTarget();
        }
    }

    private function createAccount(string $username, string $email, string $password, string $confirmation, bool $manager): User
    {
        if ($manager) {
            $this->assertManagerTarget();
        } elseif (config('heji.profile') !== null) {
            $this->assertTarget();
        }

        $username = Str::lower(trim($username));
        $email = Str::lower(trim($email));

        if (strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'Password exceeds 72 bytes.']);
        }

        Validator::make([
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'username' => $this->usernameRules(),
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::min(16)->mixedCase()->letters()->numbers()->symbols()->uncompromised()],
        ])->validate();

        return DB::transaction(function () use ($username, $email, $password, $manager): User {
            DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');

            if ($manager) {
                $this->requireVerifiedDeveloper();

                if (User::query()->whereKey(User::MANAGER_ID)->exists()) {
                    throw ValidationException::withMessages(['username' => 'The reserved manager account already exists.']);
                }
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages(['email' => 'Account already exists.']);
            }

            if (User::query()->where('username', $username)->exists()) {
                throw ValidationException::withMessages(['username' => 'Account identifier already exists.']);
            }

            $user = new User([
                'username' => $username,
                'email' => $email,
                'password' => $password,
            ]);
            $user->is_site_admin = false;

            if ($manager) {
                $user->id = User::MANAGER_ID;
                $user->manager_confirmed_at = now();
            } elseif (! User::query()->whereKey(User::DEVELOPER_ID)->exists()) {
                $user->id = User::DEVELOPER_ID;
            } else {
                // Never allocate either reserved ID to an ordinary account.
                // Also handle a sequence behind explicitly inserted accounts.
                do {
                    $next = DB::selectOne("select nextval(pg_get_serial_sequence('users', 'id')) as id");
                    if ($next === null || ! isset($next->id)) {
                        throw new RuntimeException('User ID sequence is unavailable.');
                    }
                    $id = (int) $next->id;
                    if ($id < 1) {
                        throw new RuntimeException('Invalid user ID sequence.');
                    }
                } while ($id <= User::MANAGER_ID || User::query()->whereKey($id)->exists());

                $user->id = $id;
            }

            $user->save();

            return $user;
        }, attempts: 3);
    }
}
