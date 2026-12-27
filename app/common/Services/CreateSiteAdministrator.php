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
        // The command performs this check before calling the service, but the
        // service must protect itself when another application path calls it.
        // The dedicated testing environment has no site profile by design.
        if (config('heji.profile') !== null) {
            $this->assertTarget();
        }

        $username = Str::lower(trim($username));
        $email = Str::lower(trim($email));

        // Bcrypt accepts at most 72 bytes, not 72 Unicode characters.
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

        return DB::transaction(function () use ($username, $email, $password): User {
            // Serialize assignments of the reserved developer ID.
            DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');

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
            $user->is_site_admin = true;
            if (! User::query()->whereKey(User::DEVELOPER_ID)->exists()) {
                $user->id = User::DEVELOPER_ID;
            }
            $user->save();

            return $user;
        });
    }
}
