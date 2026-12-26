<?php

namespace App\recipe\Http\Middleware;

use App\common\Foundation\SiteProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureRecipeProfile
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array(config('heji.profile'), [SiteProfile::Recipe->value, SiteProfile::RecipeDev->value], true), 404);

        return $next($request);
    }
}
