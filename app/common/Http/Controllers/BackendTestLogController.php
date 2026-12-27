<?php

namespace App\common\Http\Controllers;

use App\common\Logging\ErrorMessage;
use App\common\Models\BackendTestLog;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

final class BackendTestLogController extends Controller
{
    public function index(Request $request): View
    {
        $view = $this->viewData($request);
        $scope = $request->query('scope');
        abort_unless($scope === null || (is_string($scope) && isset($view['scopes'][$scope])), 404);

        $logs = BackendTestLog::query()
            ->whereIn('scope', $scope === null ? array_keys($view['scopes']) : [$scope])
            ->orderByDesc('id')
            ->simplePaginate(25)
            ->appends(['scope' => $scope]);

        return view('common::backend.test-logs.index', [...$view, 'scope' => $scope, 'logs' => $logs]);
    }

    public function create(Request $request): View
    {
        return view('common::backend.test-logs.form', $this->viewData($request));
    }

    public function store(Request $request): RedirectResponse
    {
        $view = $this->viewData($request);
        $data = $request->validate([
            'scope' => ['required', 'string', Rule::in(array_keys($view['scopes']))],
            'status' => ['required', 'string', Rule::in(array_keys(BackendTestLog::STATUSES))],
            'title' => ['required', 'string', 'max:160', 'regex:/\A[^\p{Cc}]+\z/u'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $entry = BackendTestLog::query()->create([
            'scope' => $data['scope'],
            'status' => $data['status'],
            'title' => Str::limit(ErrorMessage::redact($data['title']), 160, ''),
            'notes' => isset($data['notes']) ? ErrorMessage::redact($data['notes']) : null,
        ]);

        return redirect()->route($view['testRoute'].'show', ['entry' => $entry->id], 303)
            ->with('test_log_status', '已新增测试记录。');
    }

    public function show(Request $request, string $entry): View
    {
        $view = $this->viewData($request);

        return view('common::backend.test-logs.show', [...$view, 'entry' => $this->find($entry, $view['scopes'])]);
    }

    public function confirmDeletion(Request $request, string $entry): View
    {
        $view = $this->viewData($request);
        $log = $this->find($entry, $view['scopes']);

        return view('common::backend.test-logs.delete', [
            ...$view,
            'entry' => $log,
            'deleteUrl' => URL::temporarySignedRoute(
                $view['testRoute'].'destroy',
                now()->addMinutes(10),
                ['entry' => $log->id, 'actor' => $request->user()?->getAuthIdentifier(), 'profile' => config('heji.profile')],
                absolute: false,
            ),
        ]);
    }

    public function destroy(Request $request, string $entry): RedirectResponse
    {
        abort_unless($request->query('actor') === (string) $request->user()?->getAuthIdentifier()
            && $request->query('profile') === config('heji.profile'), 403);

        $view = $this->viewData($request);
        $log = $this->find($entry, $view['scopes']);
        abort_unless(BackendTestLog::query()->whereKey($log->id)->delete() === 1, 404);

        return redirect()->route($view['testRoute'].'index', status: 303)
            ->with('test_log_status', '已删除测试记录。');
    }

    /** @param array<string, string> $scopes */
    private function find(string $id, array $scopes): BackendTestLog
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);

        return BackendTestLog::query()->whereIn('scope', array_keys($scopes))->findOrFail($key);
    }

    /** @return array{siteName: string, homeRoute: string, testRoute: string, scopes: array<string, string>} */
    private function viewData(Request $request): array
    {
        $module = Str::before((string) $request->route()?->getName(), '.');
        $site = match ($module) {
            'shop' => '店铺后台',
            'stock' => '库存后台',
            'recipe' => '食谱后台',
            default => throw new LogicException('Test log route is missing its backend module.'),
        };

        return [
            'siteName' => $site,
            'homeRoute' => $module.'.backend.home',
            'testRoute' => $module.'.backend.test-logs.',
            'scopes' => BackendTestLog::scopes($module),
        ];
    }
}
