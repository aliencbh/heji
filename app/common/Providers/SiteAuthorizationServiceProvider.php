<?php

namespace App\common\Providers;

use App\Models\User;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class SiteAuthorizationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (['shop', 'stock', 'recipe'] as $module) {
            Gate::define($module.'.admin', fn (User $user): bool => $this->canAccess($user, $module));
        }
    }

    private function canAccess(User $user, string $module): bool
    {
        $selected = match ($this->app->make(ConfigRepository::class)->get('heji.profile')) {
            'shop', 'shop.dev' => 'shop',
            'stock', 'stock.dev' => 'stock',
            'recipe', 'recipe.dev' => 'recipe',
            default => null,
        };

        // Team membership and mutable in-memory attributes do not grant site access.
        return $selected === $module && $user->exists
            && User::query()->whereKey($user->getKey())
                ->whereNotNull('email_verified_at')
                ->where('is_site_admin', true)
                ->exists();
    }
}
