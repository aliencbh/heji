<?php

namespace App\common\Providers;

use App\common\Services\BackendAccess;
use App\common\Services\BackendPages;
use App\Models\User;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class SiteAuthorizationServiceProvider extends ServiceProvider
{
    public function boot(BackendAccess $access): void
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
            foreach (['roles.manage', 'roles.create'] as $ability) {
                Gate::define($module.'.'.$ability, fn (User $user): bool => $this->matchesSite($module)
                    && ($access->isDeveloper($user) || $access->isManager($user)));
            }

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
