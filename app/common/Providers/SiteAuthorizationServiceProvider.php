<?php

namespace App\common\Providers;

use App\common\Models\BackendRole;
use App\common\Services\BackendAccess;
use App\common\Services\BackendPages;
use App\common\Services\RoleAdministrators;
use App\Models\User;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class SiteAuthorizationServiceProvider extends ServiceProvider
{
    public function boot(BackendAccess $access, RoleAdministrators $administrators): void
    {
        Gate::before(function (User $user, string $ability) use ($access): ?bool {
            if (preg_match('/^(shop|stock|recipe)\.backend\.(.+)$/', $ability, $matches) !== 1) {
                return null;
            }

            return $this->matchesSite($matches[1])
                && $access->allows($user, $matches[2]);
        });

        foreach (['shop', 'stock', 'recipe'] as $module) {
            // Retain the legacy ability name for compatibility, but never grant
            // it through the retired administrator flag or a custom role.
            Gate::define($module.'.admin', fn (User $user): bool => $this->matchesSite($module)
                && $access->isDeveloper($user));
            Gate::define($module.'.developer', fn (User $user): bool => $this->matchesSite($module)
                && $access->isDeveloper($user));
            Gate::define($module.'.manager', fn (User $user): bool => $this->matchesSite($module)
                && $access->isManager($user));

            // Keep role-management abilities separate from the assignable
            // backend permission catalog. The manage ability can later be
            // extended to role administrators without widening creation.
            foreach (['roles.create', 'roles.administrator', 'roles.delete'] as $ability) {
                Gate::define($module.'.'.$ability, fn (User $user): bool => $this->matchesSite($module)
                    && ($access->isDeveloper($user) || $access->isManager($user)));
            }

            Gate::define($module.'.roles.manage', fn (User $user): bool => $this->matchesSite($module)
                && ($access->isDeveloper($user) || $access->isManager($user)
                    || $administrators->managedRoleId($user) !== null));
            Gate::define($module.'.roles.view', fn (User $user, string $roleId): bool => $this->matchesSite($module)
                && ($access->isDeveloper($user) || $access->isManager($user)
                    || $administrators->manages($user, $roleId)));

            $manageBusinessRole = function (User $user, string $roleId) use ($module, $access, $administrators): bool {
                if (! $this->matchesSite($module)) {
                    return false;
                }

                if ($access->isDeveloper($user)) {
                    return true;
                }

                if ($access->isManager($user)) {
                    // The fixed manager role itself remains developer-managed.
                    return BackendRole::query()->whereKey($roleId)
                        ->whereNull('system_key')->where('name', '<>', '经理')->exists();
                }

                return $administrators->manages($user, $roleId);
            };

            Gate::define($module.'.roles.permissions', $manageBusinessRole);
            Gate::define($module.'.roles.membership', $manageBusinessRole);

            // Role-scoped identity remains separate from mutation abilities.
            Gate::define($module.'.roles.own', fn (User $user, string $roleId): bool => $this->matchesSite($module)
                && $administrators->manages($user, $roleId));

            foreach (array_keys(BackendPages::labels()) as $page) {
                Gate::define($module.'.backend.'.$page, fn (User $user): bool => $this->matchesSite($module)
                    && $access->allows($user, $page));
            }
        }
    }

    private function matchesSite(string $module): bool
    {
        $selected = match ($this->app->make(ConfigRepository::class)->get('heji.profile')) {
            'shop', 'shop.dev' => 'shop',
            'stock', 'stock.dev' => 'stock',
            'recipe', 'recipe.dev' => 'recipe',
            default => null,
        };

        return $selected === $module;
    }
}
