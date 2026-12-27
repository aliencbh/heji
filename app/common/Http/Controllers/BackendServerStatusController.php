<?php

namespace App\common\Http\Controllers;

use App\common\Services\ServerStatusService;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use LogicException;

final class BackendServerStatusController extends Controller
{
    public function index(Request $request, ServerStatusService $status): View
    {
        return view('common::backend.server-status.index', [
            ...$this->viewData($request),
            'status' => $status->snapshot(),
        ]);
    }

    public function networkTest(Request $request, ServerStatusService $status): Response
    {
        $data = $request->validate([
            'bytes' => ['required', 'integer', 'min:16384', 'max:1048576'],
        ]);

        return response($status->payload((int) $data['bytes']), 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{siteName: string, homeRoute: string, statusRoute: string} */
    private function viewData(Request $request): array
    {
        $module = Str::before((string) $request->route()?->getName(), '.');
        $site = match ($module) {
            'shop' => '店铺后台',
            'stock' => '库存后台',
            'recipe' => '食谱后台',
            default => throw new LogicException('Server status route is missing its backend module.'),
        };

        return ['siteName' => $site, 'homeRoute' => $module.'.backend.home', 'statusRoute' => $module.'.backend.server-status.'];
    }
}
