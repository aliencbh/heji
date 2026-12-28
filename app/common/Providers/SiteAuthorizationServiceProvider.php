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
            Gate::define($module.'.admin', fn (User $user): bool => $this->matchesSite($module)
                && ($access->isDeveloper($user) || $this->isSiteAdministrator($user)));
            Gate::define($module.'.developer', fn (User $user): bool => $this->matchesSite($module)
                && $access->isDeveloper($user));

            foreach (array_keys(BackendPages::labels()) as $page) {
                Gate::define($module.'.backend.'.$page, fn (User $user): bool => $this->matchesSite($module)
                    && $access->allows($user, $page));
            }
        }
    }

    private function isSiteAdministrator(User $user): bool
    {
        // Team membership and mutable in-memory attributes do not grant site access.
        return $user->exists
            && User::query()->whereKey($user->getOriginal('id'))
                ->whereNotNull('email_verified_at')
                ->where('is_site_admin', true)
                ->exists();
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
