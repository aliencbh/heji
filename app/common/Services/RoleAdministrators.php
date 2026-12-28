<?php

namespace App\common\Services;

use App\common\Models\BackendRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RoleAdministrators
{
    public function eligible(BackendRole $role): bool
    {
        return $role->exists && $role->system_key === null && $role->name !== '经理';
    }

    /** @return LengthAwarePaginator<int, User> */
    public function members(BackendRole $role): LengthAwarePaginator
    {
        abort_unless($this->eligible($role), 403);

        return User::query()->where('backend_role_id', $role->id)
            ->where('id', '>', User::MANAGER_ID)
            ->where('is_role_admin', true)
            ->whereNotNull('email_verified_at')
            ->whereNotNull('username')
            ->orderBy('username')->orderBy('id')
            ->paginate(25, ['id', 'username'], 'administrators_page');
    }

    /** Return the currently verified, persisted administrator scope. */
    public function managedRoleId(User $user): ?string
    {
        $id = $user->getOriginal('id');
        if (! $user->exists || ! is_int($id) || $id <= User::MANAGER_ID) {
            return null;
        }

        $roleId = User::query()->whereKey($id)
            ->where('is_role_admin', true)
            ->whereNotNull('email_verified_at')
            ->whereNotNull('username')
            ->whereHas('backendRole', function (Builder $query): void {
                $query->whereNull('system_key')->where('name', '<>', '经理');
            })->value('backend_role_id');

        return is_string($roleId) ? $roleId : null;
    }

    public function manages(User $user, string $roleId): bool
    {
        return $this->managedRoleId($user) === $roleId;
    }

    /** Each appointment/revocation changes only the specified account. */
    public function change(User $actor, string $module, string $roleId, string $operation, ?string $username, ?int $accountId): void
    {
        $ability = $module.'.roles.administrator';
        Gate::forUser($actor)->authorize($ability);

        abort_unless(
            ($operation === 'assign' && is_string($username) && $username !== '' && $accountId === null)
            || ($operation === 'revoke' && $username === null && $accountId !== null && $accountId > User::MANAGER_ID),
            422,
        );

        DB::transaction(function () use ($actor, $ability, $roleId, $operation, $username, $accountId): void {
            $role = BackendRole::query()->lockForUpdate()->findOrFail($roleId);
            abort_unless($this->eligible($role), 403);

            $freshActor = User::query()->lockForUpdate()->find($actor->getOriginal('id'));
            abort_if($freshActor === null, 403);
            Gate::forUser($freshActor)->authorize($ability);

            $query = User::query()->where('backend_role_id', $role->id)
                ->where('id', '>', User::MANAGER_ID);

            if ($operation === 'assign') {
                $candidate = $query->where('username', Str::lower(trim($username)))
                    ->whereNotNull('email_verified_at')->lockForUpdate()->first();

                if ($candidate === null) {
                    throw ValidationException::withMessages(['username' => '请选择已验证邮箱的当前角色成员。']);
                }

                if (! $candidate->is_role_admin) {
                    $candidate->forceFill(['is_role_admin' => true])->save();
                }

                return;
            }

            $candidate = $query->whereKey($accountId)->lockForUpdate()->first();

            if ($candidate === null) {
                throw ValidationException::withMessages(['account_id' => '此账号不属于当前角色，请刷新页面。']);
            }

            if ($candidate->is_role_admin) {
                $candidate->forceFill(['is_role_admin' => false])->save();
            }
        }, attempts: 3);
    }
}
