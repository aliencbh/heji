<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Gate;

class CatalogAccess
{
    public function handle($request, Closure $next)
    {
        $resource = $request->route('resource');
        abort_unless(in_array($resource, ['products', 'ingredients', 'recipes'], true), 404);

        $site = $request->attributes->get('site');
        abort_unless(
            ($site === 'shop' && $resource === 'products') ||
            ($site === 'stock' && $resource === 'products') ||
            ($site === 'recipe' && in_array($resource, ['ingredients', 'recipes'], true)),
            404
        );

        $permission = $resource === 'products' ? 'catalog' : $resource;
        Gate::authorize('page', $permission);

        $action = match ($request->route()->getActionMethod()) {
            'form', 'save' => $request->route('id') ? 'edit' : 'create',
            'delete' => 'delete',
            default => $request->boolean('csv') ? 'export' : null,
        };

        if ($action !== null) {
            Gate::authorize('page', $permission.'.'.$action);
        }

        return $next($request);
    }
}
