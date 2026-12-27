<?php

namespace App\common\Http\Controllers;

use App\common\Logging\ErrorMessage;
use App\common\Models\BackendErrorLog;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

final class BackendErrorLogController extends Controller
{
    public function index(Request $request): View
    {
        $kind = $request->query('kind');
        abort_unless($kind === null || (is_string($kind) && isset(BackendErrorLog::KINDS[$kind])), 404);
        $logs = BackendErrorLog::query()
            ->when($kind, fn ($query) => $query->where('kind', $kind))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->simplePaginate(25)->appends(['kind' => $kind]);

        return view('common::backend.error-logs.index', [
            ...$this->viewData($request),
            'kind' => $kind,
            'logs' => $logs,
        ]);
    }

    public function show(Request $request, string $entry): View
    {
        return view('common::backend.error-logs.show', [
            ...$this->viewData($request),
            'entry' => $this->find($entry),
        ]);
    }

    public function create(Request $request): View
    {
        return view('common::backend.error-logs.form', $this->viewData($request));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'level' => ['required', 'string', Rule::in(array_keys(BackendErrorLog::LEVELS))],
            'message' => ['required', 'string', 'max:12000'],
            'notes' => ['nullable', 'string', 'max:4000'],
            'resolved' => ['required', 'boolean'],
        ]);

        $entry = new BackendErrorLog([
            'level' => $data['level'],
            'message' => ErrorMessage::redact($data['message']),
            'notes' => is_string($data['notes'] ?? null) ? ErrorMessage::redact($data['notes']) : null,
            'resolved' => (bool) $data['resolved'],
        ]);
        $entry->forceFill(['kind' => 'manual', 'source' => '人工记录', 'occurred_at' => now()])->save();

        return redirect()->route($this->viewData($request)['errorRoute'].'show', ['entry' => $entry->id], 303)
            ->with('error_log_status', '已新增错误记录。');
    }

    public function confirmDeletion(Request $request, string $entry): View
    {
        $log = $this->find($entry);
        $view = $this->viewData($request);

        return view('common::backend.error-logs.delete', [
            ...$view,
            'entry' => $log,
            'deleteUrl' => URL::temporarySignedRoute(
                $view['errorRoute'].'destroy',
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
        $this->find($entry)->delete();

        return redirect()->route($this->viewData($request)['errorRoute'].'index', status: 303)
            ->with('error_log_status', '已删除错误记录。');
    }

    private function find(string $id): BackendErrorLog
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);

        return BackendErrorLog::query()->findOrFail($key);
    }

    /** @return array{siteName: string, homeRoute: string, errorRoute: string} */
    private function viewData(Request $request): array
    {
        $module = Str::before((string) $request->route()?->getName(), '.');
        $site = match ($module) {
            'shop' => '店铺后台',
            'stock' => '库存后台',
            'recipe' => '食谱后台',
            default => throw new LogicException('Error log route is missing its backend module.'),
        };

        return ['siteName' => $site, 'homeRoute' => $module.'.backend.home', 'errorRoute' => $module.'.backend.error-logs.'];
    }
}
