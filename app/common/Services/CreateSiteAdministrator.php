<?php

namespace App\common\Services;

use App\Actions\Teams\CreateTeam;
use App\common\Foundation\SiteApplication;
use App\common\Foundation\SiteProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CreateSiteAdministrator
{
    public function __construct(private CreateTeam $createTeam) {}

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
    public function create(string $name, string $email, string $password, string $confirmation): User
    {
        // The command performs this check before calling the service, but the
        // service must protect itself when another application path calls it.
        // The dedicated testing environment has no site profile by design.
        if (config('heji.profile') !== null) {
            $this->assertTarget();
        }

        $name = trim($name);
        $email = Str::lower(trim($email));
        $username = Str::of(Str::before($email, '@'))
            ->lower()
            ->replaceMatches('/[^a-z0-9._-]+/', '_')
            ->trim('._-')
            ->substr(0, 64)
            ->value();

        $username = $username !== '' ? $username : 'user';

        // Bcrypt accepts at most 72 bytes, not 72 Unicode characters.
        if (strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'Password exceeds 72 bytes.']);
        }

        Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:200'],
            'username' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9._-]{2,63}$/'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::min(16)->mixedCase()->letters()->numbers()->symbols()->uncompromised()],
        ])->validate();

        return DB::transaction(function () use ($name, $username, $email, $password): User {
            if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                throw ValidationException::withMessages(['email' => 'Account already exists.']);
            }

            if (User::query()->where('username', $username)->exists()) {
                throw ValidationException::withMessages(['username' => 'Account identifier already exists.']);
            }

            $user = User::create([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password' => $password,
            ]);
            $user->forceFill(['is_site_admin' => true])->save();
            $this->createTeam->handle($user, $name."'s Team", isPersonal: true);

            return $user;
        });
    }
}
