<?php

namespace App\common\Services;

use App\common\Models\BackendRole;
use App\Models\User;

final class BackendAccess
{
    public function isDeveloper(User $user): bool
    {
        return $user->exists && $user->getOriginal('id') === User::DEVELOPER_ID
            && User::query()->whereKey(User::DEVELOPER_ID)->whereNotNull('email_verified_at')->exists();
    }

    public function allows(User $user, string $page): bool
    {
        if (! $user->exists) {
            return false;
        }

        if ($this->isDeveloper($user)) {
            return true;
        }

        // Fail closed for retired, unknown and developer-only permissions.
        // Stored role data must never override the current assignable catalog.
        if (! array_key_exists($page, BackendPages::labels())) {
            return false;
        }

        $account = User::query()->with('backendRole')
            ->whereKey($user->getOriginal('id'))
            ->whereNotNull('email_verified_at')
            ->first(['id', 'backend_role_id', 'is_site_admin']);
        $role = $account?->is_site_admin
            ? BackendRole::query()->where('system_key', BackendRole::ADMINISTRATOR)->first()
            : $account?->backendRole;

        return $role !== null && $role->system_key !== BackendRole::DEVELOPER
            && in_array($page, $role->pages, true)
            && (! str_starts_with($page, 'categories.') || in_array('categories.index', $role->pages, true));
    }
}
