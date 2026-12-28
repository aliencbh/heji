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

final class RoleMemberships
{
    /**
     * Only the current role's login names and administrator flags are needed.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function members(User $actor, string $module, BackendRole $role): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize($module.'.roles.membership', [$role->id]);
        abort_unless($role->exists && $role->system_key === null, 403);

        return User::query()
            ->where('backend_role_id', $role->id)
            ->where('id', '>', User::MANAGER_ID)
            ->whereNotNull('username')
            ->orderBy('username')->orderBy('id')
            ->paginate(25, ['id', 'username', 'is_role_admin'], 'members_page');
    }

    /**
     * A scoped administrator may only enroll unassigned verified accounts
     * and remove ordinary members of their own role. Global managers can
     * transfer members between business roles. Reserved identities are
     * never membership targets.
     */
    public function change(
        User $actor,
        string $module,
        string $roleId,
        string $operation,
        string $username,
        ?int $accountId,
    ): void {
        $ability = $module.'.roles.membership';
        Gate::forUser($actor)->authorize($ability, [$roleId]);

        abort_unless(
            in_array($operation, ['assign', 'remove'], true)
                && trim($username) !== ''
                && ($accountId === null || $accountId > 0)
                && ($operation !== 'assign' || $accountId === null),
            422,
        );

        DB::transaction(function () use ($actor, $module, $roleId, $operation, $username, $accountId, $ability): void {
            // Match the role-first locking order used by permission updates,
            // administrator designation and role deletion.
            $role = BackendRole::query()->where(function (Builder $query): void {
                $query->whereNull('system_key')->orWhere('system_key', BackendRole::DEVELOPER);
            })->lockForUpdate()->findOrFail($roleId);
            abort_unless($role->system_key === null, 403);

            $freshActor = User::query()->lockForUpdate()->find($actor->getOriginal('id'));
            abort_if($freshActor === null, 403);
            Gate::forUser($freshActor)->authorize($ability, [$roleId]);

            $developer = Gate::forUser($freshActor)->allows($module.'.developer');
            $global = Gate::forUser($freshActor)->allows($module.'.roles.create');

            // Preserve the existing developer-only username removal API.
            // All delegated removals must bind the immutable account ID.
            if ($operation === 'remove' && ! $developer && $accountId === null) {
                throw ValidationException::withMessages(['account_id' => '请选择要移除的账号。']);
            }

            $query = User::query()->where('username', Str::lower(trim($username)));
            if ($operation === 'remove' && $accountId !== null) {
                $query->whereKey($accountId);
            }
            $account = $query->lockForUpdate()->first();

            if ($operation === 'assign' && $account === null) {
                throw ValidationException::withMessages(['username' => '找不到账号']);
            }

            if ($account === null || $account->id <= User::MANAGER_ID) {
                throw ValidationException::withMessages([
                    'username' => '找不到可通过此页面调整角色的账号。',
                ]);
            }

            // Scoped administrators must not seize another role's members,
            // change their own administrator grant or revoke another admin.
            if (! $global) {
                abort_if($account->is_role_admin, 403);
                abort_if($account->backend_role_id !== null && $account->backend_role_id !== $role->id, 403);
            }

            // The fixed manager role and any system role are managed only
            // by the developer, including transfers out of those roles.
            if (! $developer && $account->backend_role_id !== null
                && $account->backend_role_id !== $role->id) {
                $source = BackendRole::query()->find($account->backend_role_id);
                abort_unless($source !== null && $source->system_key === null && $source->name !== '经理', 403);
            }

            if ($operation === 'remove') {
                if ($account->backend_role_id !== $role->id) {
                    throw ValidationException::withMessages(['username' => '此账号没有当前角色。']);
                }

                $account->forceFill([
                    'backend_role_id' => null,
                    'is_role_admin' => false,
                ])->save();

                return;
            }

            if ($account->email_verified_at === null) {
                throw ValidationException::withMessages(['username' => '请先完成账号邮箱验证。']);
            }

            // Idempotent re-assignment must preserve an existing admin grant.
            if ($account->backend_role_id === $role->id) {
                return;
            }

            // Moving an account never transfers its administrator grant.
            $account->forceFill([
                'backend_role_id' => $role->id,
                'is_role_admin' => false,
            ])->save();
        }, attempts: 3);
    }
}
