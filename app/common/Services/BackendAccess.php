<?php

namespace App\common\Services;

use App\common\Models\BackendRole;
use App\Models\User;

final class BackendAccess
{
    public function role(User $user): ?BackendRole
    {
        if (! $user->exists) {
            return null;
        }

        $account = User::query()->with('backendRole')
            ->whereKey($user->getKey())
            ->whereNotNull('email_verified_at')
            ->first(['id', 'backend_role_id', 'is_site_admin']);

        if ($account?->backendRole?->system_key === BackendRole::DEVELOPER) {
            return $account->is_site_admin ? $account->backendRole : null;
        }

        if ($account?->is_site_admin) {
            return BackendRole::query()->where('system_key', BackendRole::ADMINISTRATOR)->first();
        }

        return $account?->backendRole;
    }

    public function allows(?BackendRole $role, string $page): bool
    {
        if ($role === null) {
            return false;
        }

        if ($role->system_key === BackendRole::DEVELOPER) {
            return true;
        }

        return in_array($page, $role->pages, true)
            && (! str_starts_with($page, 'categories.') || in_array('categories.index', $role->pages, true));
    }
}
