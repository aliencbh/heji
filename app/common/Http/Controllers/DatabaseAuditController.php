<?php

namespace App\common\Http\Controllers;

use App\common\Models\DatabaseAuditEntry;
use App\common\Services\DatabaseAudit;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;
use LogicException;

final class DatabaseAuditController extends Controller
{
    public function index(Request $request, DatabaseAudit $audit): View
    {
        $sources = $audit->sources();
        $validator = Validator::make($request->query(), $this->filterRules($sources));
        abort_if($validator->fails(), 404);
        $filter = $validator->validated();

        return view('common::backend.database-audit.index', [
            ...$this->viewData($request),
            'sources' => $sources,
            'operations' => DatabaseAudit::OPERATIONS,
            'filter' => $filter,
            'entries' => $audit->filtered($filter)->orderByDesc('id')->simplePaginate(25)->appends($filter),
        ]);
    }

    public function show(Request $request, string $source, string $entry): View
    {
        $id = filter_var($entry, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return view('common::backend.database-audit.show', [
            ...$this->viewData($request),
            'entry' => DatabaseAuditEntry::query()->where('source_table', $source)->findOrFail($id),
            'operations' => DatabaseAudit::OPERATIONS,
        ]);
    }

    public function confirmDeletion(Request $request, DatabaseAudit $audit): View
    {
        $data = $request->validate([
            ...$this->filterRules($audit->sources()),
            'scope' => ['required', 'string', Rule::in(['selected', 'filtered'])],
            'ids' => ['required_if:scope,selected', 'array', 'list', 'min:1', 'max:25'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        $actor = $request->user()?->getAuthIdentifier();
        abort_unless(is_int($actor), 403);
        $filter = array_filter(['source' => $data['source'] ?? null, 'operation' => $data['operation'] ?? null]);
        $query = $audit->filtered($filter);
        $selection = [...$filter, 'scope' => $data['scope']];

        if ($data['scope'] === 'selected') {
            $ids = $query->whereIntegerInRaw('id', $data['ids'])->orderBy('id')->pluck('id')->all();
            $selection['ids'] = $ids;
            $count = count($ids);
        } else {
            $selection['upper'] = (int) $query->max('id');
            $count = $audit->selected($selection)->count();
        }

        if ($count === 0) {
            throw ValidationException::withMessages(['ids' => '没有可以删除的日志。']);
        }

        $view = $this->viewData($request);

        return view('common::backend.database-audit.delete', [
            ...$view,
            'filter' => $filter,
            'operations' => DatabaseAudit::OPERATIONS,
            'selection' => $selection,
            'count' => $count,
            'deleteUrl' => URL::temporarySignedRoute(
                $view['auditRoute'].'destroy',
                now()->addMinutes(10),
                [...$selection, 'nonce' => (string) Str::uuid(), 'actor' => $actor, 'profile' => config('heji.profile')],
                absolute: false,
            ),
        ]);
    }

    public function destroy(Request $request, DatabaseAudit $audit): RedirectResponse
    {
        $actor = $request->user()?->getAuthIdentifier();
        abort_unless(is_int($actor)
            && $request->query('actor') === (string) $actor
            && $request->query('profile') === config('heji.profile'), 403);

        // The signature covers the URL query. Never read deletion scope from the request body.
        $payload = Validator::make($request->query(), [
            ...$this->filterRules($audit->sources()),
            'scope' => ['required', 'string', Rule::in(['selected', 'filtered'])],
            'ids' => ['required_if:scope,selected', 'array', 'list', 'min:1', 'max:25'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
            'upper' => ['required_if:scope,filtered', 'integer', 'min:1'],
            'nonce' => ['required', 'uuid'],
        ])->validate();

        $filter = array_filter([
            'source' => (string) ($payload['source'] ?? ''),
            'operation' => (string) ($payload['operation'] ?? ''),
        ]);
        $selection = [...$filter, 'scope' => (string) $payload['scope']];
        if ($selection['scope'] === 'selected') {
            $selection['ids'] = array_map(intval(...), array_values($payload['ids']));
        } else {
            $selection['upper'] = (int) $payload['upper'];
        }

        $count = $audit->purge((string) $payload['nonce'], $actor, $selection);

        return redirect()->route($this->viewData($request)['auditRoute'].'index', $filter, 303)
            ->with('audit_status', $count === null ? '这次删除确认已使用。' : '已删除 '.$count.' 条数据库日志。');
    }

    /**
     * @param  list<string>  $sources
     * @return array<string, list<In|string>>
     */
    private function filterRules(array $sources): array
    {
        return [
            'source' => ['nullable', 'string', Rule::in($sources)],
            'operation' => ['nullable', 'string', Rule::in(array_keys(DatabaseAudit::OPERATIONS))],
        ];
    }

    /** @return array{siteName: string, homeRoute: string, auditRoute: string} */
    private function viewData(Request $request): array
    {
        $module = Str::before((string) $request->route()?->getName(), '.');
        $site = match ($module) {
            'shop' => '店铺后台',
            'stock' => '库存后台',
            'recipe' => '食谱后台',
            default => throw new LogicException('Database audit route is missing its backend module.'),
        };

        return ['siteName' => $site, 'homeRoute' => $module.'.backend.home', 'auditRoute' => $module.'.backend.database-audit.'];
    }
}
