<?php

namespace App\common\Providers;

use App\common\Models\BackendRole;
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
        foreach (['shop', 'stock', 'recipe'] as $module) {
            Gate::define($module.'.admin', fn (User $user): bool => $this->canAccess($user, $module));
            Gate::define($module.'.developer', fn (User $user): bool => $this->matchesSite($module)
                && $access->role($user)?->system_key === BackendRole::DEVELOPER);

            foreach (array_keys(BackendPages::labels()) as $page) {
                Gate::define($module.'.backend.'.$page, fn (User $user): bool => $this->matchesSite($module)
                    && $access->allows($access->role($user), $page));
            }
        }
    }

    private function canAccess(User $user, string $module): bool
    {
        // Team membership and mutable in-memory attributes do not grant site access.
        return $this->matchesSite($module) && $user->exists
            && User::query()->whereKey($user->getKey())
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
