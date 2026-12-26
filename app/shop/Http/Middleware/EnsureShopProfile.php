<?php

namespace App\shop\Http\Middleware;

use App\common\Foundation\SiteProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureShopProfile
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array(config('heji.profile'), [SiteProfile::Shop->value, SiteProfile::ShopDev->value], true), 404);

        return $next($request);
    }
}
