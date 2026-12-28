<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use RuntimeException;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        foreach (['username', 'email'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = Str::lower(trim($input[$field]));
            }
        }

        $validated = Validator::make($input, [
            'username' => $this->usernameRules(),
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($validated): User {
            $user = User::create([
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);

            // The migration reserves IDs 1 and 2 at the sequence level.
            // Roll back the entire registration if that invariant is broken.
            if ($user->id <= User::MANAGER_ID) {
                throw new RuntimeException('The reserved account ID policy is not installed.');
            }

            return $user;
        }, attempts: 3);
    }
}
