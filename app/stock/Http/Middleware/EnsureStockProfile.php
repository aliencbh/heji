<?php

namespace App\stock\Http\Middleware;

use App\common\Foundation\SiteProfile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureStockProfile
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(in_array(config('heji.profile'), [SiteProfile::Stock->value, SiteProfile::StockDev->value], true), 404);

        return $next($request);
    }
}
