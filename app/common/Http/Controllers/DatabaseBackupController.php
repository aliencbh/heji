<?php

namespace App\common\Http\Controllers;

use App\common\Models\BackendDatabaseBackup;
use App\common\Services\DatabaseBackupException;
use App\common\Services\DatabaseBackupManager;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

final class DatabaseBackupController extends Controller
{
    public function index(Request $request, DatabaseBackupManager $manager): View
    {
        $filter = $request->validate($this->filterRules());
        [$from, $to] = $this->dateRange($filter);
        $backups = BackendDatabaseBackup::query()
            ->when($from, fn ($query) => $query->where('started_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('started_at', '<=', $to))
            ->orderByDesc('started_at')->orderByDesc('id')
            ->simplePaginate(25)->appends($filter);

        return view('common::backend.database-backups.index', [
            ...$this->viewData($request),
            'backups' => $backups,
            'filter' => $filter,
            'settings' => $manager->settings(),
        ]);
    }

    public function updateSettings(Request $request, DatabaseBackupManager $manager): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'interval_minutes' => ['required', 'integer', 'min:1', 'max:43200'],
        ]);
        $manager->updateSettings((bool) $data['enabled'], (int) $data['interval_minutes'], (int) $request->user()->getAuthIdentifier());

        return redirect()->route($this->viewData($request)['backupRoute'].'index', status: 303)
            ->with('backup_status', '已保存自动备份设置。');
    }

    public function store(Request $request, DatabaseBackupManager $manager): RedirectResponse
    {
        try {
            $backup = $manager->create((int) $request->user()->getAuthIdentifier());
        } catch (DatabaseBackupException $exception) {
            throw ValidationException::withMessages(['backup' => $exception->getMessage()]);
        }

        return redirect()->route($this->viewData($request)['backupRoute'].'show', ['entry' => $backup->id], status: 303)
            ->with('backup_status', '已创建完整数据库备份。');
    }

    public function show(Request $request, string $entry): View
    {
        return view('common::backend.database-backups.show', [
            ...$this->viewData($request),
            'entry' => $this->find($entry),
        ]);
    }

    public function download(Request $request, string $entry, DatabaseBackupManager $manager): mixed
    {
        $backup = $this->find($entry);
        abort_unless($backup->status === BackendDatabaseBackup::COMPLETED, 404);
        $path = $manager->pathFor($backup->file_name);
        abort_unless(is_file($path) && is_readable($path), 404);

        return response()->download($path, $backup->file_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function confirmDeletion(Request $request, string $entry): View
    {
        $backup = $this->find($entry);
        abort_if($backup->status === BackendDatabaseBackup::RUNNING, 409);
        $view = $this->viewData($request);

        return view('common::backend.database-backups.delete', [
            ...$view,
            'entry' => $backup,
            'deleteUrl' => URL::temporarySignedRoute(
                $view['backupRoute'].'destroy',
                now()->addMinutes(10),
                ['entry' => $backup->id, 'actor' => $request->user()?->getAuthIdentifier(), 'profile' => config('heji.profile')],
                absolute: false,
            ),
        ]);
    }

    public function destroy(Request $request, string $entry, DatabaseBackupManager $manager): RedirectResponse
    {
        abort_unless($request->query('actor') === (string) $request->user()?->getAuthIdentifier()
            && $request->query('profile') === config('heji.profile'), 403);

        try {
            $manager->delete($this->find($entry));
        } catch (DatabaseBackupException $exception) {
            throw ValidationException::withMessages(['backup' => $exception->getMessage()]);
        }

        return redirect()->route($this->viewData($request)['backupRoute'].'index', status: 303)
            ->with('backup_status', '已删除数据库备份。');
    }

    private function find(string $id): BackendDatabaseBackup
    {
        $key = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($key === false, 404);

        return BackendDatabaseBackup::query()->findOrFail($key);
    }

    /** @return array<string, list<string>> */
    private function filterRules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $filter
     * @return array{CarbonImmutable|null, CarbonImmutable|null}
     */
    private function dateRange(array $filter): array
    {
        $from = $this->parseDate($filter['from'] ?? null, startOfDay: true);
        $to = $this->parseDate($filter['to'] ?? null, startOfDay: false);
        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            throw ValidationException::withMessages(['to' => '结束日期不能早于开始日期。']);
        }

        return [$from, $to];
    }

    private function parseDate(?string $value, bool $startOfDay): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        // Reject noncanonical input, including embedded NUL bytes, before parsing.
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value) !== 1) {
            throw ValidationException::withMessages(['date' => '日期格式无效。']);
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (InvalidFormatException) {
            throw ValidationException::withMessages(['date' => '日期格式无效。']);
        }

        if ($date === null || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages(['date' => '日期格式无效。']);
        }

        return $startOfDay ? $date->startOfDay() : $date->endOfDay();
    }

    /** @return array{siteName: string, homeRoute: string, backupRoute: string} */
    private function viewData(Request $request): array
    {
        $module = Str::before((string) $request->route()?->getName(), '.');
        $site = match ($module) {
            'shop' => '店铺后台',
            'stock' => '库存后台',
            'recipe' => '食谱后台',
            default => throw new LogicException('Database backup route is missing its backend module.'),
        };

        return ['siteName' => $site, 'homeRoute' => $module.'.backend.home', 'backupRoute' => $module.'.backend.database-backups.'];
    }
}
