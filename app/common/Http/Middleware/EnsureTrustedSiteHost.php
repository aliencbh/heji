<?php

namespace App\common\Http\Middleware;

use App\common\Foundation\SiteProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTrustedSiteHost
{
    private const PROFILES_BY_HOST = [
        'shop.laravel.frontend' => [SiteProfile::Shop, SiteProfile::ShopDev],
        'shop.laravel.backend' => [SiteProfile::Shop, SiteProfile::ShopDev],
        'stock.laravel.frontend' => [SiteProfile::Stock, SiteProfile::StockDev],
        'stock.laravel.backend' => [SiteProfile::Stock, SiteProfile::StockDev],
        'recipe.laravel.backend' => [SiteProfile::Recipe, SiteProfile::RecipeDev],
    ];

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $selected = config('heji.profile');

        if ($selected === null && ! app()->isProduction()) {
            return $next($request);
        }

        $profile = is_string($selected) ? SiteProfile::tryFrom($selected) : null;
        abort_if($selected !== null && $profile === null, 400);

        $host = $request->getHost();
        $assignedProfiles = self::PROFILES_BY_HOST[$host] ?? null;

        if ($assignedProfiles !== null) {
            abort_unless(in_array($profile, $assignedProfiles, true), 404);
        } else {
            $url = config('app.url');
            $configuredHost = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

            abort_unless(is_string($configuredHost) && $host === strtolower($configuredHost), 400);
        }

        return $next($request);
    }
}
