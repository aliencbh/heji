<?php

namespace App\common\Services;

use App\Models\User;

final class BackendAccess
{
    public function isDeveloper(User $user): bool
    {
        return $user->exists && $user->getOriginal('id') === User::DEVELOPER_ID
            && User::query()->whereKey(User::DEVELOPER_ID)->whereNotNull('email_verified_at')->exists();
    }

    public function isManager(User $user): bool
    {
        // ID 2 alone is insufficient on an upgraded database: an ordinary
        // account may already own that ID. Require explicit provisioning.
        return $user->exists && $user->getOriginal('id') === User::MANAGER_ID
            && User::query()->whereKey(User::MANAGER_ID)
                ->whereNotNull('email_verified_at')
                ->whereNotNull('manager_confirmed_at')
                ->exists();
    }

    public function allows(User $user, string $page): bool
    {
        if (! $user->exists) {
            return false;
        }

        if ($this->isDeveloper($user)) {
            return true;
        }

        // Verified management identities need the backend landing page to
        // reach their management menu, not additional business permissions.
        if ($page === 'home' && ($this->isManager($user)
            || app(RoleAdministrators::class)->managedRoleId($user) !== null)) {
            return true;
        }

        // Only currently assignable business permissions may be granted.
        if (! array_key_exists($page, BackendPages::labels())) {
            return false;
        }

        $account = User::query()->with('backendRole')
            ->whereKey($user->getOriginal('id'))
            ->whereNotNull('email_verified_at')
            ->first(['id', 'backend_role_id']);

        // The historical is_site_admin flag is never an authorization source.
        // Only explicitly assigned, non-system roles can grant business access.
        $role = $account?->backendRole;

        return $role !== null && $role->system_key === null
            && in_array($page, $role->pages, true)
            && (! str_starts_with($page, 'categories.') || in_array('categories.index', $role->pages, true));
    }
}
